<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 命令：php think freeadmin:app 新建业务应用
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\command;

use app\common\model\AuthNode;
use app\common\model\Menu;
use app\common\model\Role;
use app\common\model\RoleNode;
use app\common\service\AppAuthScaffold;
use app\common\service\AppProfile;
use app\common\service\GeneratedAppService;
use app\common\service\InstallService;
use app\common\service\MenuService;
use app\common\service\NodeService;
use app\common\service\SubjectService;
use think\console\Command;
use think\console\Input;
use think\console\input\Option;
use think\console\Output;
use think\facade\Db;

/**
 * 新建业务应用命令
 * 用法：php think freeadmin:app --name=shop --title=商城 --type=admin
 * type=admin 后台应用：生成左侧菜单、登录界面、权限节点与默认角色
 * type=front 前台应用：生成登录界面，不创建后台菜单与默认角色
 * 生成 app/{name} 目录结构（controller/model/validate/view）、应用级中间件与应用配置，
 * 输出默认 Index/Login 控制器，并自动写入权限节点。
 * 可选能力：
 * 1) --subject=1 绑定主体表（应用核心实体，如机构/企业），管理员与业务数据按主体隔离
 * 2) --auth=independent 独立权限体系（应用自建管理员/部门/角色表，在应用内维护；菜单与权限节点由总后台统一管理）
 */
class AddApp extends Command
{
    /** 保留应用名，禁止占用（仅包含实际存在的系统内置应用） */
    protected const RESERVED = ['admin', 'api', 'install', 'common'];

    /** 已创建的文件，异常时回滚 */
    protected array $created = [];

    /** 本次新建的数据表，异常时回滚（MySQL DDL 隐式提交，只能手工 DROP） */
    protected array $createdTables = [];

    /** 初始管理员（独立权限体系，仅在命令输出中展示一次，不写入生成标记） */
    protected array $initialAdmin = [];

    protected function configure(): void
    {
        $this->setName('freeadmin:app')
            ->addOption('name', null, Option::VALUE_REQUIRED, '应用目录名（小写字母数字下划线）')
            ->addOption('title', null, Option::VALUE_OPTIONAL, '应用中文名（布局标题与菜单使用）', '业务应用')
            ->addOption('type', null, Option::VALUE_OPTIONAL, '应用类型：admin=后台应用（菜单/登录/角色） front=前台应用（仅登录）', 'admin')
            ->addOption('menu', null, Option::VALUE_OPTIONAL, '后台应用是否自动创建左侧菜单（1=创建，0=不创建）', '1')
            ->addOption('subject', null, Option::VALUE_OPTIONAL, '是否绑定主体表（1=绑定，管理员与业务数据按主体隔离）', '0')
            ->addOption('subject-table', null, Option::VALUE_OPTIONAL, '主体表名（如 fa_org，省略库前缀时自动补全）', '')
            ->addOption('subject-pk', null, Option::VALUE_OPTIONAL, '主体表主键字段', 'id')
            ->addOption('subject-title', null, Option::VALUE_OPTIONAL, '主体名称（如 机构/企业/门店）', '主体')
            ->addOption('auth', null, Option::VALUE_OPTIONAL, '权限体系：inherit=与总后台同表 independent=独立权限表', 'inherit')
            ->addOption('force', null, Option::VALUE_OPTIONAL, '目录已存在时是否继续补齐文件（1=继续补齐，0=中止）', '0')
            ->setDescription('创建一个新的业务应用骨架');
    }

    protected function execute(Input $input, Output $output): int
    {
        $name  = strtolower(trim((string) $input->getOption('name')));
        $title = trim((string) $input->getOption('title')) ?: '业务应用';
        $force = (string) $input->getOption('force') === '1';
        $type  = strtolower(trim((string) $input->getOption('type')));
        if (!in_array($type, GeneratedAppService::TYPES, true)) {
            $output->writeln('<error>--type 仅支持 admin（后台应用）或 front（前台应用）</error>');
            return 1;
        }
        // 前台应用不参与后台菜单体系
        $menu = $type === 'admin' && (string) $input->getOption('menu') === '1';

        if ($name === '' || !preg_match('/^[a-z][a-z0-9_]*$/', $name)) {
            $output->writeln('<error>--name 必须以小写字母开头，仅允许小写字母、数字与下划线</error>');
            return 1;
        }
        if (in_array($name, self::RESERVED, true)) {
            $output->writeln('<error>--name 不能使用保留名：' . implode(',', self::RESERVED) . '</error>');
            return 1;
        }

        // 主体绑定与权限体系（前台应用仅支持默认：不绑定主体 + 继承总后台权限）
        $subject      = (string) $input->getOption('subject') === '1';
        $subjectPk    = trim((string) $input->getOption('subject-pk')) ?: 'id';
        $subjectTitle = trim((string) $input->getOption('subject-title')) ?: '主体';
        $subjectTable = $subject ? $this->normalizeTable((string) $input->getOption('subject-table')) : '';
        $auth         = strtolower(trim((string) $input->getOption('auth'))) ?: 'inherit';
        if (!in_array($auth, ['inherit', 'independent'], true)) {
            $output->writeln('<error>--auth 仅支持 inherit（与总后台同表）或 independent（独立权限表）</error>');
            return 1;
        }
        if ($type === 'front' && ($subject || $auth === 'independent')) {
            $output->writeln('<error>前台应用不支持绑定主体表或独立权限体系</error>');
            return 1;
        }
        if ($subject) {
            $error = $this->validateSubject($subjectTable, $subjectPk);
            if ($error !== '') {
                $output->writeln('<error>' . $error . '</error>');
                return 1;
            }
        }
        $profile = $this->profile($name, $title, $subject, $subjectTable, $subjectPk, $subjectTitle, $auth);

        $appDir = root_path('app') . $name;
        if (is_dir($appDir) && !$force) {
            $output->writeln('<error>应用目录已存在：app/' . $name . '（如需补齐文件请加 --force=1）</error>');
            return 1;
        }

        try {
            $this->makeDirectory($appDir);
            $this->makeFile($appDir . DIRECTORY_SEPARATOR . 'middleware.php', $this->middlewareTemplate($type));
            $this->makeFile($appDir . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'app.php', $this->configTemplate($name, $title, $profile));
            $this->makeFile($appDir . DIRECTORY_SEPARATOR . 'controller' . DIRECTORY_SEPARATOR . 'Index.php', $this->indexTemplate($name, $title, $type));
            $this->makeFile(
                $appDir . DIRECTORY_SEPARATOR . 'controller' . DIRECTORY_SEPARATOR . 'Login.php',
                $this->loginTemplate($name, $title, $profile['independent'])
            );
            if ($type === 'admin') {
                // 后台应用：框架页 + iframe 欢迎页 + 后台布局（复用 admin 布局）
                $this->makeFile($appDir . DIRECTORY_SEPARATOR . 'view' . DIRECTORY_SEPARATOR . 'index' . DIRECTORY_SEPARATOR . 'index.html', $this->frameTemplate($name, $title));
                $this->makeFile($appDir . DIRECTORY_SEPARATOR . 'view' . DIRECTORY_SEPARATOR . 'index' . DIRECTORY_SEPARATOR . 'welcome.html', $this->welcomeTemplate($title));
                $this->makeLayout($appDir);
            } else {
                // 前台应用：单页展示，不生成后台布局与菜单
                $this->makeFile($appDir . DIRECTORY_SEPARATOR . 'view' . DIRECTORY_SEPARATOR . 'index' . DIRECTORY_SEPARATOR . 'index.html', $this->frontIndexTemplate($title));
            }
            $this->makeFile($appDir . DIRECTORY_SEPARATOR . 'view' . DIRECTORY_SEPARATOR . 'login' . DIRECTORY_SEPARATOR . 'index.html', $this->loginViewTemplate($name, $title));
            $this->makePageShell($appDir, $title);
            // 应用内权限管理页面（独立权限：管理员/部门/角色；继承+主体：主体绑定）
            foreach (AppAuthScaffold::files($name, $title, $profile) as $relative => $content) {
                $this->makeFile($appDir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, (string) $relative), $content);
            }
            // 独立权限表 / 主体映射表（已存在时跳过，新建的表记入回滚列表）
            if ($profile['independent']) {
                $tables = AppAuthScaffold::tables($profile, $title);
            } elseif ($profile['subject']['enabled']) {
                $tables = AppAuthScaffold::bindTable($profile, $title);
            } else {
                $tables = [];
            }
            foreach ($tables as $table => $ddl) {
                $this->makeTable((string) $table, (string) $ddl);
            }
            // 生成标记：后台应用管理据此识别「可删除的生成应用」与前后台类型
            $this->makeFile($appDir . DIRECTORY_SEPARATOR . GeneratedAppService::MARKER, $this->markerTemplate($profile, $type, $menu));
        } catch (\Throwable $e) {
            $this->rollback();
            $this->rollbackTables();
            $output->writeln('<error>创建失败，已回滚本次新建文件：' . $e->getMessage() . '</error>');
            return 1;
        }

        // 自动注册默认节点（多应用模式下无需手工修改 config/app.php）
        NodeService::register($name, 'Index', 'index', $title . '首页', $name, $type === 'admin' ? 1 : 0);
        if ($type === 'admin') {
            NodeService::register($name, 'Index', 'welcome', $title . '欢迎页', $name, 0);
        }
        NodeService::register($name, 'Login', 'index', $title . '登录页', $name, 0);
        NodeService::register($name, 'Login', 'captcha', $title . '图形验证码', $name, 0);
        NodeService::register($name, 'Login', 'dologin', $title . '账号登录', $name, 0);
        NodeService::register($name, 'Login', 'logout', $title . '退出登录', $name, 0);
        // 扫描应用内生成的权限管理控制器（注解节点）；菜单创建依赖节点已注册
        NodeService::scan($name);
        if ($type === 'admin') {
            if ($menu) {
                $parentId = MenuService::ensureAppMenu($name, $title);
                $this->makeAppMenus($name, $profile, $parentId);
            }
            // 应用默认角色：独立权限写独立角色表，继承权限写总后台角色表
            if ($profile['independent']) {
                $roleId = $this->makeIndependentRole($profile, $title);
                $this->initialAdmin = $this->makeInitialAdmin($profile, $title, $roleId);
            } else {
                $this->makeDefaultRole($name, $title);
            }
        }
        NodeService::clearCache();
        AppProfile::flush();

        $output->writeln('<info>应用创建成功：app/' . $name . '（' . ($type === 'admin' ? '后台应用' : '前台应用') . '）</info>');
        foreach ($this->created as $file) {
            $output->writeln('  + ' . str_replace(root_path(), '', $file));
        }
        if ($profile['subject']['enabled']) {
            $output->writeln('<comment>主体绑定：</comment>' . $subjectTitle . '（表 ' . $subjectTable . '，主键 ' . $subjectPk . '）');
            $output->writeln('  业务模块自动追加 subject_id 过滤与填充，普通管理员仅能查看与操作本主体数据（超管不受限）');
        }
        if ($profile['independent']) {
            $output->writeln('<comment>权限体系：</comment>独立（' . $profile['auth']['admin_table'] . ' / ' . $profile['auth']['dept_table'] . ' / ' . $profile['auth']['role_table'] . ' / ' . $profile['auth']['menu_table'] . '）');
            $output->writeln('  管理员/部门/角色在应用内维护；菜单与权限节点由总后台统一管理（已创建应用菜单并在总后台导航生成入口）');
            if ($this->initialAdmin !== []) {
                $output->writeln('<comment>初始管理员：</comment>' . $this->initialAdmin['username'] . ' / ' . $this->initialAdmin['password'] . '（请登录后立即修改密码）');
            }
        } else {
            $output->writeln('<comment>权限体系：</comment>继承总后台（共用管理员/角色/部门/菜单等权限相关的表）' . ($profile['subject']['enabled'] ? '；请到应用内【主体绑定】为总后台管理员分配主体' : ''));
        }
        $output->writeln('<comment>下一步：</comment>');
        $output->writeln('  1) 登录地址：/' . $name . '/login/index' . ($profile['independent'] ? '（使用本应用独立管理员账号登录）' : '（使用后台管理员账号登录）'));
        if ($type === 'admin') {
            $output->writeln('  2) 首页地址：/' . $name . '/index/index' . ($menu ? '；总后台导航已创建「' . $title . '」目录（含菜单管理/权限节点入口，自动按本应用筛选）' : '；未创建导航，可在【菜单管理】中新增'));
            if ($profile['independent']) {
                $output->writeln('  3) 已创建应用默认角色「' . $title . '管理员」并绑定本应用全部节点，初始管理员已加入该角色；菜单请到总后台【菜单管理】选择应用「' . $name . '」维护');
            } else {
                $output->writeln('  3) 已在【角色管理】创建默认角色「' . $title . '管理员」（应用：' . $name . '），可分配给管理员');
            }
        } else {
            $output->writeln('  2) 首页地址：/' . $name . '/index/index（前台应用不生成后台左侧菜单）');
        }
        $step = $type === 'admin' ? 4 : 3;
        $output->writeln('  ' . $step . ') 使用 php think freeadmin:build --app=' . $name . ' --table=fa_xxx --controller=Xxx 生成业务模块');
        $output->writeln('  ' . ($step + 1) . ') 可在【代码生成 - 应用管理】中一键删除本应用（含创建时生成的权限表；业务数据表保留）');

        return 0;
    }

    /**
     * 生成标记内容（后台应用管理读取）
     * @param array  $profile
     * @param string $type
     * @param bool   $menu
     * @return string
     */
    protected function markerTemplate(array $profile, string $type = 'admin', bool $menu = true): string
    {
        $data = [
            'name'       => $profile['name'],
            'title'      => $profile['title'],
            'type'       => $type,
            'menu'       => $menu ? 1 : 0,
            'subject'    => [
                'enabled' => $profile['subject']['enabled'] ? 1 : 0,
                'table'   => (string) $profile['subject']['table'],
                'pk'      => (string) $profile['subject']['pk'],
                'title'   => (string) $profile['subject']['title'],
            ],
            'auth'       => $profile['auth'],
            'generator'  => 'freeadmin:app',
            'version'    => (string) config('freeadmin.version', '1.0.0'),
            'created_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s'),
        ];
        return (string) json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL;
    }

    /**
     * 构造应用配置档案（与 AppProfile::normalize 输出保持一致）
     * @param string $name
     * @param string $title
     * @param bool   $subject
     * @param string $subjectTable
     * @param string $subjectPk
     * @param string $subjectTitle
     * @param string $auth
     * @return array
     */
    protected function profile(string $name, string $title, bool $subject, string $subjectTable, string $subjectPk, string $subjectTitle, string $auth): array
    {
        $prefix = $this->tablePrefix();

        return [
            'name'        => $name,
            'title'       => $title,
            'independent' => $auth === 'independent',
            'subject'     => [
                'enabled' => $subject && $subjectTable !== '',
                'table'   => $subject ? $subjectTable : '',
                'pk'      => $subjectPk,
                'title'   => $subjectTitle,
            ],
            'auth'        => [
                'mode'                => $auth,
                'admin_table'         => $prefix . $name . '_admin',
                'dept_table'          => $prefix . $name . '_dept',
                'role_table'          => $prefix . $name . '_role',
                'admin_role_table'    => $prefix . $name . '_admin_role',
                'role_node_table'     => $prefix . $name . '_role_node',
                'admin_subject_table' => $prefix . $name . '_admin_subject',
                // 独立权限的应用菜单表（完整一套权限：管理员/部门/角色/菜单）
                'menu_table'          => $auth === 'independent' ? $prefix . $name . '_menu' : '',
            ],
        ];
    }

    /**
     * 校验主体表配置
     * @param string $table 完整表名（已补全库前缀）
     * @param string $pk    主键字段
     * @return string 错误信息，空字符串表示通过
     */
    protected function validateSubject(string $table, string $pk): string
    {
        if ($table === '' || preg_match('/^[A-Za-z0-9_]+$/', $table) !== 1) {
            return '--subject=1 时必须通过 --subject-table 指定主体表（仅允许字母、数字与下划线）';
        }
        if (preg_match('/^[A-Za-z0-9_]+$/', $pk) !== 1) {
            return '--subject-pk 仅允许字母、数字与下划线';
        }
        if (!SubjectService::tableExists($table)) {
            return '主体表不存在：' . $table;
        }
        $prefix = $this->tablePrefix();
        $bare   = $prefix !== '' && str_starts_with($table, $prefix) ? substr($table, strlen($prefix)) : $table;
        if (in_array($bare, array_merge(InstallService::SYSTEM_TABLES, ['migrations']), true)) {
            return '主体表不能使用系统表：' . $table;
        }
        $columns = $this->tableColumns($table);
        if ($columns !== [] && !in_array($pk, $columns, true)) {
            return '主体表 ' . $table . ' 不存在字段：' . $pk;
        }
        return '';
    }

    /**
     * 表名归一化：未带库前缀时自动补全
     * @param string $table
     * @return string
     */
    protected function normalizeTable(string $table): string
    {
        $table = trim($table);
        if ($table === '') {
            return '';
        }
        $prefix = $this->tablePrefix();
        if ($prefix !== '' && !str_starts_with($table, $prefix)) {
            $table = $prefix . $table;
        }
        return $table;
    }

    /**
     * 数据库表前缀
     * @return string
     */
    protected function tablePrefix(): string
    {
        $prefix = (string) config('database.connections.' . config('database.default', 'mysql') . '.prefix', 'fa_');
        return $prefix === '' ? 'fa_' : $prefix;
    }

    /**
     * 数据表字段列表
     * @param string $table
     * @return array<int,string>
     */
    protected function tableColumns(string $table): array
    {
        try {
            $rows = Db::query('SHOW COLUMNS FROM `' . preg_replace('/[^A-Za-z0-9_]/', '', $table) . '`');
        } catch (\Throwable $e) {
            return [];
        }
        $columns = [];
        foreach ((array) $rows as $row) {
            $columns[] = (string) ($row['Field'] ?? '');
        }
        return $columns;
    }

    /**
     * 建表（已存在时跳过；新建的表记入回滚列表）
     * @param string $table
     * @param string $ddl
     * @return void
     */
    protected function makeTable(string $table, string $ddl): void
    {
        if ($table === '' || SubjectService::tableExists($table)) {
            return;
        }
        Db::execute($ddl);
        $this->createdTables[] = $table;
    }

    /**
     * 回滚本次新建的数据表（DROP，吞掉异常避免掩盖原始错误）
     * @return void
     */
    protected function rollbackTables(): void
    {
        foreach (array_reverse($this->createdTables) as $table) {
            try {
                Db::execute('DROP TABLE IF EXISTS `' . preg_replace('/[^A-Za-z0-9_]/', '', (string) $table) . '`');
            } catch (\Throwable $e) {
                continue;
            }
        }
        $this->createdTables = [];
    }

    /**
     * 创建应用导航菜单
     * 总后台：应用目录（不跳业务应用）下自动创建「菜单管理」「权限节点」两个总后台管理页入口
     * 独立权限：应用内菜单（管理员/部门/角色）写入应用自己的菜单表
     * 节点必须先由 NodeService::scan() 注册，否则菜单 URL 校验不通过
     * @param string $name
     * @param array  $profile
     * @param int    $parentId
     * @return void
     */
    protected function makeAppMenus(string $name, array $profile, int $parentId): void
    {
        // 总后台管理页入口：点击进入总后台菜单管理/权限节点页面，并自动按本应用筛选
        $entries = [
            ['title' => '菜单管理', 'url' => 'admin/menu/index?app=' . $name, 'node_sign' => 'admin/menu/index', 'icon' => 'layui-icon-menu-fill', 'sort' => 10],
            ['title' => '权限节点', 'url' => 'admin/node/index?app=' . $name, 'node_sign' => 'admin/node/index', 'icon' => 'layui-icon-vercode', 'sort' => 20],
        ];
        foreach ($entries as $item) {
            if (Menu::where('app', '=', 'admin')->where('url', '=', (string) $item['url'])->find() !== null) {
                continue;
            }
            MenuService::save([
                'pid'       => $parentId,
                'app'       => 'admin',
                'type'      => 1,
                'title'     => (string) $item['title'],
                'icon'      => (string) $item['icon'],
                'url'       => (string) $item['url'],
                'node_sign' => (string) $item['node_sign'],
                'sort'      => (int) $item['sort'],
                'status'    => 1,
                'target'    => 0,
            ]);
        }
        // 独立权限：初始化应用自己的菜单（管理员/部门/角色），不再写入总后台菜单表
        if ($profile['independent']) {
            $this->makeAppOwnMenus($name, $profile);
            return;
        }
        // 继承权限：主体绑定等应用内页面入口挂在应用目录下
        $sort = 30;
        foreach (AppAuthScaffold::menus($name, $profile) as $item) {
            $url = (string) ($item['url'] ?? '');
            if ($url === '') {
                continue;
            }
            if (Menu::where('node_sign', '=', $url)->find() === null) {
                MenuService::save([
                    'pid'       => $parentId,
                    'app'       => $name,
                    'type'      => 1,
                    'title'     => (string) ($item['title'] ?? $url),
                    'icon'      => (string) ($item['icon'] ?? 'layui-icon-app'),
                    'url'       => $url,
                    'node_sign' => (string) ($item['node_sign'] ?? $url),
                    'sort'      => $sort,
                    'status'    => 1,
                    'target'    => 0,
                ]);
            }
            $sort += 10;
        }
    }

    /**
     * 独立权限：初始化应用内菜单（管理员/部门/角色）
     * @param string $name
     * @param array  $profile
     * @return void
     */
    protected function makeAppOwnMenus(string $name, array $profile): void
    {
        $table = (string) ($profile['auth']['menu_table'] ?? '');
        if ($table === '' || !SubjectService::tableExists($table)) {
            return;
        }
        $now  = time();
        $sort = 10;
        foreach (AppAuthScaffold::menus($name, $profile) as $item) {
            $sign = (string) ($item['node_sign'] ?? '');
            if ($sign !== '' && Db::table($table)->where('node_sign', '=', $sign)->find() !== null) {
                $sort += 10;
                continue;
            }
            Db::table($table)->insert([
                'app'         => $name,
                'pid'         => 0,
                'type'        => 1,
                'title'       => (string) ($item['title'] ?? ''),
                'icon'        => (string) ($item['icon'] ?? 'layui-icon-app'),
                'url'         => (string) ($item['url'] ?? ''),
                'node_sign'   => $sign,
                'target'      => 0,
                'sort'        => $sort,
                'status'      => 1,
                'create_time' => $now,
                'update_time' => $now,
            ]);
            $sort += 10;
        }
    }

    /**
     * 独立权限：创建应用默认角色（独立角色表）并绑定本应用全部节点
     * @param array  $profile
     * @param string $title
     * @return int 角色 ID（0 表示角色表缺失未创建）
     */
    protected function makeIndependentRole(array $profile, string $title): int
    {
        $roleTable     = (string) $profile['auth']['role_table'];
        $roleNodeTable = (string) $profile['auth']['role_node_table'];
        $roleName      = $title . '管理员';
        if ($roleTable === '' || $roleNodeTable === '' || !SubjectService::tableExists($roleTable)) {
            return 0;
        }
        $exists = Db::table($roleTable)->where('name', $roleName)->where('subject_id', 0)->find();
        if ($exists !== null) {
            return (int) $exists['id'];
        }
        $now    = time();
        $roleId = (int) Db::table($roleTable)->insertGetId([
            'subject_id'  => 0,
            'pid'         => 0,
            'name'        => $roleName,
            'remark'      => '生成应用时自动创建，默认拥有本应用全部节点',
            'sort'        => 0,
            'status'      => 1,
            'create_time' => $now,
            'update_time' => $now,
        ]);
        $nodeIds = AuthNode::where('app', '=', $profile['name'])->where('status', '=', 1)->column('id');
        $rows = [];
        foreach ($nodeIds as $nodeId) {
            $rows[] = ['role_id' => $roleId, 'node_id' => (int) $nodeId];
        }
        if ($rows !== []) {
            Db::table($roleNodeTable)->insertAll($rows);
        }
        return $roleId;
    }

    /**
     * 独立权限：创建初始管理员（admin / 随机密码，仅命令输出可见）
     * @param array  $profile
     * @param string $title
     * @param int    $roleId 默认角色 ID（0 表示未创建，不建关联）
     * @return array{username:string,password:string} 空数组表示未创建（表缺失或已存在 admin）
     */
    protected function makeInitialAdmin(array $profile, string $title, int $roleId = 0): array
    {
        $table = (string) $profile['auth']['admin_table'];
        if ($table === '' || !SubjectService::tableExists($table)) {
            return [];
        }
        if (Db::table($table)->where('username', 'admin')->find() !== null) {
            return [];
        }
        $password = substr(str_shuffle('ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz23456789'), 0, 12);
        $now      = time();
        $adminId  = (int) Db::table($table)->insertGetId([
            'subject_id'      => 0,
            'dept_id'         => 0,
            'username'        => 'admin',
            'password'        => password_hash($password, PASSWORD_DEFAULT),
            'nickname'        => $title . '超管',
            'avatar'          => '',
            'mobile'          => '',
            'email'           => '',
            'is_super'        => 1,
            'status'          => 1,
            'login_fail'      => 0,
            'lock_until'      => 0,
            'login_token'     => '',
            'last_login_time' => 0,
            'last_login_ip'   => '',
            'remark'          => '生成应用时自动创建，请及时修改密码',
            'create_time'     => $now,
            'update_time'     => $now,
        ]);
        // 绑定应用默认角色，保证角色管理/权限分配页面开箱可用
        $adminRoleTable = (string) ($profile['auth']['admin_role_table'] ?? '');
        if ($roleId > 0 && $adminRoleTable !== '' && SubjectService::tableExists($adminRoleTable)) {
            Db::table($adminRoleTable)->insert(['admin_id' => $adminId, 'role_id' => $roleId]);
        }
        return ['username' => 'admin', 'password' => $password];
    }

    /**
     * 创建应用默认角色并绑定本应用全部节点
     * @param string $name
     * @param string $title
     * @return void
     */
    protected function makeDefaultRole(string $name, string $title): void
    {
        $roleName = $title . '管理员';
        $exists   = Role::where('app', '=', $name)->where('name', '=', $roleName)->find();
        if ($exists !== null) {
            return;
        }
        $role = Role::create([
            'pid'        => 0,
            'app'        => $name,
            'name'       => $roleName,
            'remark'     => '生成应用时自动创建，默认拥有本应用全部节点',
            'sort'       => 0,
            'status'     => 1,
            'data_scope' => 0,
            'dept_ids'   => '',
        ]);
        $nodeIds = AuthNode::where('app', '=', $name)->where('status', '=', 1)->column('id');
        if ($nodeIds === []) {
            return;
        }
        $rows = [];
        foreach ($nodeIds as $nodeId) {
            $rows[] = ['role_id' => (int) $role['id'], 'node_id' => (int) $nodeId];
        }
        (new RoleNode())->saveAll($rows);
    }

    /**
     * 创建应用基础目录
     * @param string $appDir
     * @return void
     */
    protected function makeDirectory(string $appDir): void
    {
        $dirs = [
            $appDir,
            $appDir . DIRECTORY_SEPARATOR . 'controller',
            $appDir . DIRECTORY_SEPARATOR . 'model',
            $appDir . DIRECTORY_SEPARATOR . 'validate',
            $appDir . DIRECTORY_SEPARATOR . 'view',
            $appDir . DIRECTORY_SEPARATOR . 'view' . DIRECTORY_SEPARATOR . 'layout',
            $appDir . DIRECTORY_SEPARATOR . 'view' . DIRECTORY_SEPARATOR . 'public',
            $appDir . DIRECTORY_SEPARATOR . 'view' . DIRECTORY_SEPARATOR . 'index',
            $appDir . DIRECTORY_SEPARATOR . 'config',
        ];
        foreach ($dirs as $dir) {
            if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
                throw new \RuntimeException('目录创建失败：' . $dir);
            }
        }
    }

    /**
     * 布局文件：优先复用后台布局（复制到本应用视图目录，绝不跨应用引用），
     * 后台布局尚未生成时写入一份独立可用的 side 布局
     * @param string $appDir
     * @return void
     */
    protected function makeLayout(string $appDir): void
    {
        $targetDir = $appDir . DIRECTORY_SEPARATOR . 'view' . DIRECTORY_SEPARATOR . 'layout';
        $adminDir  = root_path('app') . 'admin' . DIRECTORY_SEPARATOR . 'view' . DIRECTORY_SEPARATOR . 'layout';

        if (is_dir($adminDir)) {
            foreach (glob($adminDir . DIRECTORY_SEPARATOR . '*.html') ?: [] as $file) {
                $target = $targetDir . DIRECTORY_SEPARATOR . basename($file);
                if (is_file($target)) {
                    continue;
                }
                if (@copy($file, $target)) {
                    $this->created[] = $target;
                }
            }
        }

        $side = $targetDir . DIRECTORY_SEPARATOR . 'side.html';
        if (!is_file($side)) {
            $this->makeFile($side, $this->layoutTemplate());
        }
    }

    /**
     * 写入文件（已存在则跳过，保证 --force 幂等）
     * @param string $content
     * @return void
     */
    protected function makeFile(string $path, string $content): void
    {
        if (is_file($path)) {
            return;
        }
        $dir = dirname($path);
        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
            throw new \RuntimeException('目录创建失败：' . $dir);
        }
        if (file_put_contents($path, $content) === false) {
            throw new \RuntimeException('文件写入失败：' . $path);
        }
        $this->created[] = $path;
    }

    /**
     * 失败回滚（仅删除本次新建的文件，不动已有文件）
     */
    protected function rollback(): void
    {
        foreach (array_reverse($this->created) as $file) {
            if (is_file($file)) {
                @unlink($file);
            }
        }
        $this->created = [];
    }

    /**
     * 独立页面外壳（app/{name}/view/public/page.html）
     * BaseAdminController::page() 会把业务视图作为片段注入 {$content}
     * 每个应用各持有一份，绝不使用框架公共 view 目录
     * @param string $appDir
     * @param string $title
     * @return void
     */
    protected function makePageShell(string $appDir, string $title): void
    {
        $target = $appDir . DIRECTORY_SEPARATOR . 'view' . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . 'page.html';
        if (is_file($target)) {
            return;
        }
        $admin = root_path('app') . 'admin' . DIRECTORY_SEPARATOR . 'view' . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . 'page.html';
        if (is_file($admin) && @copy($admin, $target)) {
            $this->created[] = $target;
            return;
        }
        $this->makeFile($target, $this->pageShellTemplate($title));
    }

    /**
     * 默认页面外壳模板
     * @param string $title
     * @return string
     */
    protected function pageShellTemplate(string $title): string
    {
        return <<<'HTML'
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="fa-csrf-token" content="{$csrf_token}">
    <title>{if condition="$page_title"}{$page_title} - {/if}{$site_name}</title>
    <link rel="stylesheet" href="/static/layui/css/layui.css">
    <link rel="stylesheet" href="/static/css/freeadmin.css">
</head>
<body class="fa-page-body">
<div class="fa-page-wrap">{$content|raw}</div>
<script>window.FA_CONFIG={app_name:'{$app_name}',page_action:'{$page_action}',js_base:'/static/js',page_script:'{$page_script}',csrf_token:'{$csrf_token}'};</script>
<script src="/static/layui/layui.js"></script>
<script src="/static/requirejs/require.js" data-main="/static/js/main"></script>
</body>
</html>
HTML;
    }

    /**
     * 应用中间件模板
     * 后台应用：登录校验 → 权限节点校验 → 表单令牌 → 操作日志
     * 前台应用：登录校验 → 表单令牌 → 操作日志（不参与 RBAC 节点鉴权）
     * @param string $type
     * @return string
     */
    protected function middlewareTemplate(string $type = 'admin'): string
    {
        $permission = $type === 'admin' ? "    \\app\\common\\middleware\\Permission::class,\n" : '';
        $php = <<<'PHP'
<?php
// +----------------------------------------------------------------------
// | 业务应用中间件（由 php think freeadmin:app 生成）
// | 顺序：登录校验 → 权限节点校验 → 表单令牌 → 操作日志
// +----------------------------------------------------------------------

declare(strict_types=1);

return [
    \app\common\middleware\AdminAuth::class,
__PERMISSION__    \app\common\middleware\FormToken::class,
    \app\common\middleware\OperationLog::class,
];

PHP;
        return str_replace('__PERMISSION__', $permission, $php);
    }

    /**
     * 应用级配置模板
     * @param string $name
     * @param string $title
     * @param array  $profile
     * @return string
     */
    protected function configTemplate(string $name, string $title, array $profile): string
    {
        $subject = $profile['subject'];
        $auth    = $profile['auth'];

        $body  = "    // 应用标识\n";
        $body .= "    'app_code'  => " . var_export($name, true) . ",\n";
        $body .= "    // 应用标题（布局标题与页面标题使用）\n";
        $body .= "    'app_title' => " . var_export($title, true) . ",\n";
        $body .= "    // 主体绑定：应用核心实体（机构/企业等），管理员与业务数据按主体隔离\n";
        $body .= "    'subject'   => [\n";
        $body .= "        'enabled' => " . ($subject['enabled'] ? 1 : 0) . ",\n";
        $body .= "        'table'   => " . var_export((string) $subject['table'], true) . ",\n";
        $body .= "        'pk'      => " . var_export((string) $subject['pk'], true) . ",\n";
        $body .= "        'title'   => " . var_export((string) $subject['title'], true) . ",\n";
        $body .= "    ],\n";
        if ($auth['mode'] === 'independent') {
            $body .= "    // 权限体系：independent=应用独立管理员/部门/角色表（应用内维护），菜单与权限节点由总后台统一管理\n";
            $body .= "    'auth'      => [\n";
            $body .= "        'mode'                => 'independent',\n";
            $body .= "        'admin_table'         => " . var_export((string) $auth['admin_table'], true) . ",\n";
            $body .= "        'dept_table'          => " . var_export((string) $auth['dept_table'], true) . ",\n";
            $body .= "        'role_table'          => " . var_export((string) $auth['role_table'], true) . ",\n";
            $body .= "        'admin_role_table'    => " . var_export((string) $auth['admin_role_table'], true) . ",\n";
            $body .= "        'role_node_table'     => " . var_export((string) $auth['role_node_table'], true) . ",\n";
            $body .= "        'menu_table'          => " . var_export((string) $auth['menu_table'], true) . ",\n";
            $body .= "    ],\n";
        } elseif ($subject['enabled']) {
            $body .= "    // 权限体系：inherit=与总后台共用权限表，仅增加管理员主体映射表\n";
            $body .= "    'auth'      => [\n";
            $body .= "        'mode'                => 'inherit',\n";
            $body .= "        'admin_subject_table' => " . var_export((string) $auth['admin_subject_table'], true) . ",\n";
            $body .= "    ],\n";
        } else {
            $body .= "    // 权限体系：inherit=与总后台共用权限表\n";
            $body .= "    'auth'      => [\n";
            $body .= "        'mode' => 'inherit',\n";
            $body .= "    ],\n";
        }

        $php = <<<'PHP'
<?php
// +----------------------------------------------------------------------
// | 应用级配置（覆盖 config/app.php，仅对本应用生效）
// +----------------------------------------------------------------------

declare(strict_types=1);

return [
__BODY__];

PHP;
        return str_replace('__BODY__', $body, $php);
    }

    /**
     * 默认控制器模板
     * 后台应用：框架页 + 欢迎页（iframe 嵌套）
     * 前台应用：单页（page 外壳，不套后台布局与菜单）
     * @param string $name
     * @param string $title
     * @param string $type
     * @return string
     */
    protected function indexTemplate(string $name, string $title, string $type = 'admin'): string
    {
        return str_replace(
            ['__NAME__', '__TITLE__'],
            [$name, $title],
            $type === 'front' ? $this->frontIndexControllerTemplate() : $this->adminIndexControllerTemplate()
        );
    }

    /**
     * 后台应用首页控制器（框架页 + iframe 欢迎页）
     * @return string
     */
    protected function adminIndexControllerTemplate(): string
    {
        return <<<'PHP'
<?php
// +----------------------------------------------------------------------
// | __TITLE__ 首页控制器（由 php think freeadmin:app 生成）
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\__NAME__\controller;

use app\common\attribute\AuthNode;
use app\common\base\BaseAdminController;

/**
 * 首页控制器
 */
class Index extends BaseAdminController
{
    /**
     * 框架页（含布局与菜单）
     * @return \think\Response
     */
    #[AuthNode(title: '__TITLE__首页', module: '__NAME__', app: '__NAME__', menu: true)]
    public function index()
    {
        return $this->render('index/index', [
            'app_title' => '__TITLE__',
            'welcome'   => '/__NAME__/index/welcome',
        ]);
    }

    /**
     * 欢迎内容（iframe 内加载）
     * @return \think\Response
     */
    #[AuthNode(title: '__TITLE__欢迎页', module: '__NAME__', app: '__NAME__')]
    public function welcome()
    {
        return $this->page('index/welcome', [
            'app_title'  => '__TITLE__',
            'page_title' => '__TITLE__',
        ]);
    }
}

PHP;
    }

    /**
     * 前台应用首页控制器（单页展示）
     * @return string
     */
    protected function frontIndexControllerTemplate(): string
    {
        return <<<'PHP'
<?php
// +----------------------------------------------------------------------
// | __TITLE__ 首页控制器（由 php think freeadmin:app 生成）
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\__NAME__\controller;

use app\common\attribute\AuthNode;
use app\common\base\BaseAdminController;

/**
 * 前台应用首页
 * 前台应用不参与后台 RBAC 权限与左侧菜单，仅保留登录校验
 */
class Index extends BaseAdminController
{
    /**
     * 首页（单页）
     * @return \think\Response
     */
    #[AuthNode(title: '__TITLE__首页', module: '__NAME__', app: '__NAME__')]
    public function index()
    {
        return $this->page('index/index', [
            'app_title'  => '__TITLE__',
            'page_title' => '__TITLE__',
        ]);
    }
}

PHP;
    }

    /**
     * 前台应用首页视图片段
     * @param string $title
     * @return string
     */
    protected function frontIndexTemplate(string $title): string
    {
        $html = <<<'HTML'
<div class="layui-card">
    <div class="layui-card-header">__TITLE__</div>
    <div class="layui-card-body">
        <p>前台应用「__TITLE__」骨架已生成。</p>
        <p>当前登录账号：{$admin.username}</p>
        <p>前台应用不参与后台 RBAC 权限与左侧菜单，可使用 <code>php think freeadmin:build</code> 生成业务模块并在本应用内自由组织页面。</p>
    </div>
</div>
HTML;
        return str_replace('__TITLE__', $title, $html);
    }

    /**
     * 应用登录控制器（后台/前台应用共用）
     * 继承权限：与总后台共用管理员账号体系；独立权限：校验应用独立管理员表
     * @param string $name
     * @param string $title
     * @param bool   $independent
     * @return string
     */
    protected function loginTemplate(string $name, string $title, bool $independent = false): string
    {
        $php = <<<'PHP'
<?php
// +----------------------------------------------------------------------
// | __TITLE__ 登录控制器（由 php think freeadmin:app 生成）
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\__NAME__\controller;

use app\common\attribute\AuthNode;
use app\common\base\BaseAdminController;
use app\common\library\Captcha;
use app\common\service\__AUTH_SERVICE__;
use think\facade\Session;
use think\Response;

/**
 * 应用独立登录入口
 * __LOGIN_DESC__
 */
class Login extends BaseAdminController
{
    /**
     * 登录页
     * @return Response
     */
    #[AuthNode(title: '__TITLE__登录页', module: '__NAME__', app: '__NAME__')]
    public function index(): Response
    {
        // 已登录直接进入本应用首页，避免重复登录
        if (__LOGIN_CHECK__) {
            return redirect('/__NAME__/index/index');
        }

        return Response::create($this->viewPath . 'login/index.html', 'view')->assign([
            'app_name'     => '__NAME__',
            'app_title'    => '__TITLE__',
            'site_name'    => (string) fa_config('site_name', 'FreeAdmin'),
            'version'      => (string) config('freeadmin.version'),
            'need_captcha' => (int) fa_config('login_captcha', 1) === 1,
            'csrf_token'   => (string) Session::get('__token__', ''),
        ]);
    }

    /**
     * 图形验证码（返回 base64，前端直接赋给 img.src）
     * @return Response
     */
    #[AuthNode(title: '__TITLE__图形验证码', module: '__NAME__', app: '__NAME__')]
    public function captcha(): Response
    {
        if ((int) fa_config('login_captcha', 1) !== 1) {
            return $this->success(['need_captcha' => 0, 'image' => '']);
        }
        $data = Captcha::create(4);

        return $this->success(['need_captcha' => 1, 'image' => $data['image']]);
    }

    /**
     * 执行登录
     * @return Response
     */
    #[AuthNode(title: '__TITLE__账号登录', module: '__NAME__', app: '__NAME__')]
    public function dologin(): Response
    {
        $data     = $this->only(['username', 'password', 'captcha']);
        $username = (string) ($data['username'] ?? '');
        $password = (string) ($data['password'] ?? '');
        if ($username === '' || $password === '') {
            return $this->error('请输入账号与密码');
        }

        $admin = __AUTH_SERVICE__::login(__LOGIN_ARG_PREFIX__$username, $password, (string) ($data['captcha'] ?? ''));

        return $this->success([
            'nickname' => $admin['nickname'],
            'url'      => '/__NAME__/index/index',
        ], '登录成功');
    }

    /**
     * 退出登录
     * @return Response
     */
    #[AuthNode(title: '__TITLE__退出登录', module: '__NAME__', app: '__NAME__')]
    public function logout(): Response
    {
        __AUTH_SERVICE__::logout();

        if ($this->request->isAjax()) {
            return $this->success(['url' => '/__NAME__/login/index'], '已退出登录');
        }
        return redirect('/__NAME__/login/index');
    }
}

PHP;
        $replace = [
            '__AUTH_SERVICE__'     => $independent ? 'AppAuthService' : 'AdminService',
            '__LOGIN_ARG_PREFIX__' => $independent ? "'__NAME__', " : '',
            '__LOGIN_DESC__'       => $independent
                ? '使用本应用独立管理员账号登录（与总后台账号隔离，验证码、失败锁定策略一致）'
                : '与总后台共用管理员账号体系（验证码、失败锁定、IP 白名单策略一致）',
            '__LOGIN_CHECK__'      => $independent
                ? "!empty(\$this->admin) && (string) (\$this->admin['app'] ?? '') === '__NAME__'"
                : '!empty($this->admin)',
            '__NAME__'             => $name,
            '__TITLE__'            => $title,
        ];
        return str_replace(array_keys($replace), array_values($replace), $php);
    }

    /**
     * 应用登录视图（自包含样式与交互，不依赖后台布局）
     * @param string $name
     * @param string $title
     * @return string
     */
    protected function loginViewTemplate(string $name, string $title): string
    {
        $html = <<<'HTML'
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="fa-csrf-token" content="{$csrf_token}">
    <title>登录 - {$app_title|htmlentities}</title>
    <link rel="stylesheet" href="/static/layui/css/layui.css">
    <style>
        html, body { height: 100%; }
        body {
            margin: 0;
            display: flex;
            align-items: center;
            justify-content: center;
            background: linear-gradient(135deg, #eef3ff 0%, #f7f9fd 55%, #eaf1ff 100%);
            font-family: -apple-system, "PingFang SC", "Microsoft YaHei", sans-serif;
            color: #1a2233;
        }
        .fa-login-card {
            width: 384px;
            max-width: calc(100vw - 32px);
            padding: 34px 32px 24px;
            border-radius: 14px;
            background: #fff;
            box-shadow: 0 18px 46px -20px rgba(31, 61, 128, .35);
        }
        .fa-login-brand { display: flex; align-items: center; gap: 10px; margin-bottom: 22px; }
        .fa-login-badge {
            display: inline-flex;
            width: 38px;
            height: 38px;
            align-items: center;
            justify-content: center;
            border-radius: 10px;
            background: linear-gradient(135deg, #4c86ff, #2f6bff);
            color: #fff;
            font-size: 20px;
        }
        .fa-login-name b { display: block; font-size: 16px; }
        .fa-login-name i { display: block; font-style: normal; font-size: 12px; color: #8a94a6; }
        .fa-login-card h1 { margin: 0 0 6px; font-size: 22px; }
        .fa-login-sub { margin: 0 0 22px; font-size: 13px; color: #8a94a6; }
        .fa-login-field { margin-bottom: 16px; }
        .fa-login-field .layui-input { height: 44px; border-color: #e3e8f0; border-radius: 8px; }
        .fa-login-field .layui-input:focus { border-color: #2f6bff; box-shadow: 0 0 0 3px rgba(47, 107, 255, .12); }
        .fa-login-captcha { display: flex; gap: 10px; }
        .fa-login-captcha .layui-input { flex: 1 1 auto; }
        .fa-login-captcha img {
            flex: 0 0 108px;
            width: 108px;
            height: 44px;
            border: 1px solid #e3e8f0;
            border-radius: 8px;
            cursor: pointer;
            background: #f7f9fd;
            object-fit: fill;
        }
        .fa-login-tip { min-height: 20px; margin-bottom: 8px; font-size: 13px; color: #d92d20; }
        .fa-login-submit {
            width: 100%;
            height: 44px;
            border: 0;
            border-radius: 8px;
            background: linear-gradient(135deg, #4c86ff, #2f6bff);
            color: #fff;
            font-size: 15px;
            letter-spacing: .2em;
            text-indent: .2em;
            cursor: pointer;
        }
        .fa-login-submit:disabled { background: #b9c6e8; cursor: not-allowed; }
        .fa-login-foot { margin-top: 18px; text-align: center; font-size: 12px; color: #aeb5bf; }
    </style>
</head>
<body>
<main class="fa-login-card">
    <div class="fa-login-brand">
        <span class="fa-login-badge"><i class="layui-icon layui-icon-app"></i></span>
        <span class="fa-login-name">
            <b>{$app_title|htmlentities}</b>
            <i>{$site_name|htmlentities}</i>
        </span>
    </div>
    <h1>账号登录</h1>
    <p class="fa-login-sub">使用管理员账号登录本应用</p>
    <form id="login-form" method="post" autocomplete="off" novalidate>
        <div class="fa-login-field">
            <input type="text" name="username" class="layui-input" placeholder="请输入账号"
                   autocomplete="username" spellcheck="false" required>
        </div>
        <div class="fa-login-field">
            <input type="password" name="password" class="layui-input" placeholder="请输入密码"
                   autocomplete="current-password" required>
        </div>
        {if condition="$need_captcha"}
        <div class="fa-login-field fa-login-captcha">
            <input type="text" name="captcha" class="layui-input" placeholder="请输入验证码"
                   maxlength="6" autocomplete="off" required>
            <img id="captcha-img" alt="点击刷新验证码" title="点击刷新验证码" src="">
        </div>
        {/if}
        <input type="hidden" name="__token__" value="{$csrf_token}">
        <div class="fa-login-tip" id="login-tip" role="status" aria-live="polite"></div>
        <button type="submit" class="fa-login-submit" id="login-submit">登 录</button>
    </form>
    <footer class="fa-login-foot">v{$version|htmlentities}</footer>
</main>
<script>
(function () {
    'use strict';

    var BASE = '/__NAME__';
    var form = document.getElementById('login-form');
    var btn = document.getElementById('login-submit');
    var tip = document.getElementById('login-tip');
    var capImg = document.getElementById('captcha-img');

    function show(msg) {
        if (tip) {
            tip.textContent = msg || '';
        } else if (msg) {
            window.alert(msg);
        }
    }

    function refreshCaptcha() {
        if (!capImg) { return; }
        fetch(BASE + '/login/captcha', {
            credentials: 'same-origin',
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        }).then(function (r) { return r.json(); }).then(function (res) {
            if (res && res.code === 0 && res.data && res.data.image) {
                capImg.src = res.data.image;
            }
        }).catch(function () { show('验证码加载失败，请刷新页面重试'); });
    }

    if (capImg) {
        capImg.addEventListener('click', refreshCaptcha);
        refreshCaptcha();
    }

    function restore() {
        btn.disabled = false;
        btn.textContent = '登 录';
    }

    form.addEventListener('submit', function (e) {
        e.preventDefault();
        show('');

        if (!form.username.value.trim()) { show('请输入账号'); form.username.focus(); return; }
        if (!form.password.value) { show('请输入密码'); form.password.focus(); return; }
        if (capImg && form.captcha && !form.captcha.value.trim()) {
            show('请输入验证码'); form.captcha.focus(); return;
        }

        btn.disabled = true;
        btn.textContent = '登录中…';

        fetch(BASE + '/login/dologin', {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: new URLSearchParams(new FormData(form)).toString()
        }).then(function (r) {
            return r.json();
        }).then(function (res) {
            if (res && res.code === 0) {
                location.href = (res.data && res.data.url) || (BASE + '/index/index');
                return;
            }
            show((res && res.msg) || '登录失败，请重试');
            if (capImg) { refreshCaptcha(); }
            if (form.captcha) { form.captcha.value = ''; }
            restore();
        }).catch(function () {
            show('网络异常，请稍后重试');
            restore();
        });
    });
})();
</script>
</body>
</html>
HTML;
        return str_replace(['__NAME__', '__TITLE__'], [$name, $title], $html);
    }

    /**
     * 框架页内容片段（由 BaseAdminController::render 注入布局的 content 区块）
     * @param string $title
     * @return string
     */
    protected function frameTemplate(string $name, string $title): string
    {
        $html = <<<'HTML'
<div class="fa-frame-wrap">
    <iframe class="fa-frame-iframe" id="fa-main-frame" src="__WELCOME__" data-title="__TITLE__" frameborder="0"></iframe>
</div>
HTML;
        return str_replace(
            ['__WELCOME__', '__TITLE__'],
            ['/' . $name . '/index/welcome', $title],
            $html
        );
    }

    /**
     * 欢迎页片段
     * @return string
     */
    protected function welcomeTemplate(string $title): string
    {
        return <<<'HTML'
<div class="layui-card">
    <div class="layui-card-header">{$app_title}</div>
    <div class="layui-card-body">
        <p>应用骨架已生成，可以使用 <code>php think freeadmin:build</code> 生成业务模块。</p>
    </div>
</div>
HTML;
    }

    /**
     * 独立可用的侧边布局（后台布局缺失时的兜底）
     */
    protected function layoutTemplate(): string
    {
        return <<<'HTML'
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{$site_name}</title>
    <link rel="stylesheet" href="/static/layui/css/layui.css">
    <link rel="stylesheet" href="/static/css/freeadmin.css">
    <link rel="stylesheet" href="/static/css/layout.css">
</head>
<body class="fa-layout-side fa-theme-{$theme}">
<div class="fa-layout">
    <aside class="fa-sidebar">
        <div class="fa-logo">{$site_name}</div>
        <div class="fa-menu" id="fa-menu"></div>
    </aside>
    <section class="fa-main">
        <header class="fa-header">
            <span class="fa-collapse"><i class="layui-icon layui-icon-spread-left"></i></span>
            <span class="fa-title">{$app_name}</span>
        </header>
        <div class="fa-content">{$content|raw}</div>
    </section>
</div>
<script src="/static/layui/layui.js"></script>
<script src="/static/requirejs/require.js" data-main="/static/js/main"></script>
</body>
</html>
HTML;
    }
}
