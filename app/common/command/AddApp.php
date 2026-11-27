<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 命令：php think freeadmin:app 新建业务应用
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\command;

use app\common\service\GeneratedAppService;
use app\common\service\MenuService;
use app\common\service\NodeService;
use think\console\Command;
use think\console\Input;
use think\console\input\Option;
use think\console\Output;

/**
 * 新建业务应用命令
 * 用法：php think freeadmin:app --name=shop --title=商城
 * 生成 app/{name} 目录结构（controller/model/validate/view）、应用级中间件与应用配置，
 * 输出默认 Index 控制器，并自动写入权限节点。
 */
class AddApp extends Command
{
    /** 保留应用名，禁止占用（含系统内置应用） */
    protected const RESERVED = ['admin', 'api', 'install', 'common', 'index'];

    /** 已创建的文件，异常时回滚 */
    protected array $created = [];

    protected function configure(): void
    {
        $this->setName('freeadmin:app')
            ->addOption('name', null, Option::VALUE_REQUIRED, '应用目录名（小写字母数字下划线）')
            ->addOption('title', null, Option::VALUE_OPTIONAL, '应用中文名（布局标题与菜单使用）', '业务应用')
            ->addOption('menu', null, Option::VALUE_OPTIONAL, '是否自动创建默认菜单（1=创建，0=不创建）', '1')
            ->addOption('force', null, Option::VALUE_OPTIONAL, '目录已存在时是否继续补齐文件（1=继续补齐，0=中止）', '0')
            ->setDescription('创建一个新的业务应用骨架');
    }

    protected function execute(Input $input, Output $output): int
    {
        $name  = strtolower(trim((string) $input->getOption('name')));
        $title = trim((string) $input->getOption('title')) ?: '业务应用';
        $force = (string) $input->getOption('force') === '1';
        $menu  = (string) $input->getOption('menu') === '1';

        if ($name === '' || !preg_match('/^[a-z][a-z0-9_]*$/', $name)) {
            $output->writeln('<error>--name 必须以小写字母开头，仅允许小写字母、数字与下划线</error>');
            return 1;
        }
        if (in_array($name, self::RESERVED, true)) {
            $output->writeln('<error>--name 不能使用保留名：' . implode(',', self::RESERVED) . '</error>');
            return 1;
        }

        $appDir = root_path('app') . $name;
        if (is_dir($appDir) && !$force) {
            $output->writeln('<error>应用目录已存在：app/' . $name . '（如需补齐文件请加 --force=1）</error>');
            return 1;
        }

        try {
            $this->makeDirectory($appDir);
            $this->makeFile($appDir . DIRECTORY_SEPARATOR . 'middleware.php', $this->middlewareTemplate());
            $this->makeFile($appDir . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'app.php', $this->configTemplate($name, $title));
            $this->makeFile($appDir . DIRECTORY_SEPARATOR . 'controller' . DIRECTORY_SEPARATOR . 'Index.php', $this->indexTemplate($name, $title));
            $this->makeFile($appDir . DIRECTORY_SEPARATOR . 'view' . DIRECTORY_SEPARATOR . 'index' . DIRECTORY_SEPARATOR . 'index.html', $this->frameTemplate($name, $title));
            $this->makeFile($appDir . DIRECTORY_SEPARATOR . 'view' . DIRECTORY_SEPARATOR . 'index' . DIRECTORY_SEPARATOR . 'welcome.html', $this->welcomeTemplate($title));
            $this->makePageShell($appDir, $title);
            $this->makeLayout($appDir);
            // 生成标记：后台应用管理据此识别「可删除的生成应用」
            $this->makeFile($appDir . DIRECTORY_SEPARATOR . GeneratedAppService::MARKER, $this->markerTemplate($name, $title));
        } catch (\Throwable $e) {
            $this->rollback();
            $output->writeln('<error>创建失败，已回滚本次新建文件：' . $e->getMessage() . '</error>');
            return 1;
        }

        // 自动注册默认节点（多应用模式下无需手工修改 config/app.php）
        NodeService::register($name, 'Index', 'index', $title . '首页', $name, 1);
        NodeService::register($name, 'Index', 'welcome', $title . '欢迎页', $name, 0);
        if ($menu) {
            MenuService::ensureAppMenu($name, $title);
        }
        NodeService::clearCache();

        $output->writeln('<info>应用创建成功：app/' . $name . '</info>');
        foreach ($this->created as $file) {
            $output->writeln('  + ' . str_replace(root_path(), '', $file));
        }
        $output->writeln('<comment>下一步：</comment>');
        $output->writeln('  1) 访问 /' . $name . '/index/index 查看默认页面');
        if ($menu) {
            $output->writeln('  2) 已创建默认菜单，刷新后台页面即可在左侧菜单看到「' . $title . '」');
        } else {
            $output->writeln('  2) 在【菜单管理】中新增菜单并绑定节点：' . $name . '/index/index');
        }
        $output->writeln('  3) 使用 php think freeadmin:build --app=' . $name . ' --table=fa_xxx --controller=Xxx 生成业务模块');
        $output->writeln('  4) 可在【代码生成 - 应用管理】中一键删除本应用（不删除数据表与业务数据）');

        return 0;
    }

    /**
     * 生成标记内容（后台应用管理读取）
     * @param string $name
     * @param string $title
     * @return string
     */
    protected function markerTemplate(string $name, string $title): string
    {
        $data = [
            'name'       => $name,
            'title'      => $title,
            'generator'  => 'freeadmin:app',
            'version'    => (string) config('freeadmin.version', '1.0.0'),
            'created_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s'),
        ];
        return (string) json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL;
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
     * 应用中间件模板（与后台同一套鉴权与日志链路）
     */
    protected function middlewareTemplate(): string
    {
        return <<<'PHP'
<?php
// +----------------------------------------------------------------------
// | 业务应用中间件（由 php think freeadmin:app 生成）
// | 顺序：登录校验 → 权限节点校验 → 表单令牌 → 操作日志
// +----------------------------------------------------------------------

declare(strict_types=1);

return [
    \app\common\middleware\AdminAuth::class,
    \app\common\middleware\Permission::class,
    \app\common\middleware\FormToken::class,
    \app\common\middleware\OperationLog::class,
];

PHP;
    }

    /**
     * 应用级配置模板
     * @param string $title
     * @return string
     */
    protected function configTemplate(string $name, string $title): string
    {
        $php = <<<'PHP'
<?php
// +----------------------------------------------------------------------
// | 应用级配置（覆盖 config/app.php，仅对本应用生效）
// +----------------------------------------------------------------------

declare(strict_types=1);

return [
    // 应用标识
    'app_code'  => '__NAME__',
    // 应用标题（布局标题与页面标题使用）
    'app_title' => '__TITLE__',
];

PHP;
        return str_replace(['__NAME__', '__TITLE__'], [$name, $title], $php);
    }

    /**
     * 默认控制器模板
     * @param string $title
     * @return string
     */
    protected function indexTemplate(string $name, string $title): string
    {
        $php = <<<'PHP'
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
        return str_replace(['__NAME__', '__TITLE__'], [$name, $title], $php);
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
