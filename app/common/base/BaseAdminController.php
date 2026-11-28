<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 后台/业务应用控制器基类
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\base;

use app\common\exception\ApiException;
use app\common\service\LayoutService;
use think\App;
use think\facade\Db;
use think\facade\Session;
use think\facade\View;
use think\Response;
use think\Validate;

/**
 * 后台与业务应用通用基类
 * 职责：
 * 1) 统一 JSON 返回格式（code/msg/data）与 Layui 表格数据格式
 * 2) 统一视图渲染方式：内容模板 + 布局模板两段渲染，布局由管理员个性化配置决定
 * 3) 统一登录态读取、权限校验、表单校验、参数接收
 */
abstract class BaseAdminController
{
    /** @var App */
    protected App $app;

    /** @var \think\Request */
    protected $request;

    /** 当前登录管理员信息（Session 缓存），未登录为 null */
    protected ?array $admin = null;

    /** 视图根目录（应用内 view），构造时确定，保证绝不使用公共 view */
    protected string $viewPath = '';

    /** 当前应用名 */
    protected string $appName = '';

    public function __construct(App $app)
    {
        $this->app     = $app;
        $this->request = $app->request;
        $this->appName = (string) $app->http->getName();
        $this->admin   = Session::get('admin') ?: null;
        $this->viewPath = $app->getAppPath() . 'view' . DIRECTORY_SEPARATOR;

        // 初始化（子类可覆盖）
        $this->initialize();
    }

    /**
     * 子类初始化钩子
     */
    protected function initialize(): void
    {
    }

    // ------------------------------------------------------------------
    // 视图渲染
    // ------------------------------------------------------------------

    /**
     * 渲染页面
     * 流程：先渲染应用内内容模板，再套入当前管理员所选布局模板
     * @param string $template 内容模板（相对当前应用 view 目录），如 admin/index
     * @param array  $vars     模板变量
     * @param string|null $layout 强制指定布局（side/side_top/top/mixed），null 则读个人配置
     * @return Response
     */
    protected function render(string $template, array $vars = [], ?string $layout = null): Response
    {
        // 1) 公共变量：登录态、应用名、节点权限集合、当前布局
        // 菜单/权限范围：总后台显示全部应用，业务应用只显示自身
        $layoutService = new LayoutService($this->app);
        $pref          = $layoutService->current();
        $menuApp       = $this->menuApp();

        $vars = array_merge([
            'app_name'    => $this->appName,
            'admin'       => $this->admin,
            'admin_name'  => (string) ($this->admin['nickname'] ?? $this->admin['username'] ?? ''),
            'layout'      => $layout ?: $pref['layout'],
            'theme'       => $pref['theme'],
            'sidebar'     => $pref['sidebar_theme'],
            'tab_mode'    => $pref['tab_mode'],
            'tab_max'     => (int) $pref['tab_max'],
            'tab_radius'  => (int) $pref['tab_radius'],
            'tab_icon'    => (int) $pref['tab_icon'],
            'collapse'    => $pref['menu_collapse'],
            'site_name'   => fa_config('site_name', 'FreeAdmin'),
            'site_logo'   => fa_config('site_logo', ''),
            'page_title'  => '后台首页',
            'menus'       => $layoutService->menus($menuApp),
            'top_menus'   => $layoutService->topMenus($menuApp),
            'auth_nodes'  => $layoutService->authNodeJson($menuApp),
            'version'     => (string) config('freeadmin.version'),
            'csrf_token'  => Session::get('__token__', ''),
            // 演示模式标记（.env [APP] DEMO_MODE）：前端据此拦截写请求并在顶栏显示徽标
            'demo'        => (int) (bool) config('freeadmin.demo.enable', false),
        ], $vars);

        // 布局模板以 JSON 接收菜单树，由前端 FA.layout 统一渲染，四种布局共用一套渲染逻辑
        $vars['menus_json']     = $this->jsonForView($vars['menus']);
        $vars['top_menus_json'] = $this->jsonForView($vars['top_menus']);
        $vars['admin_json']     = $this->jsonForView((object) $vars['admin']);
        $vars['auth_nodes']     = (string) $vars['auth_nodes'];

        // 2) 渲染内容模板（应用内 view 目录）
        $content = View::fetch($this->viewPath . $template . '.html', $vars);

        // 3) 布局非法时回退 side，保证不报错
        $layoutName = $vars['layout'];
        if (!in_array($layoutName, (array) config('freeadmin.admin.layout_list'), true)) {
            $layoutName = 'side';
        }
        $layoutFile = $this->viewPath . 'layout/' . $layoutName . '.html';
        if (!is_file($layoutFile)) {
            $layoutFile = $this->viewPath . 'layout/side.html';
        }

        $vars['content'] = $content;
        return Response::create($layoutFile, 'view')->assign($vars);
    }

    /**
     * 渲染独立页面（业务列表页 / 表单页）
     * 这些页面在 iframe 或弹层 iframe 中打开，必须是完整 HTML 文档，
     * 不能再套入后台布局（否则菜单会嵌套重复）。
     * 结构：应用内 view/public/page.html 外壳 + 应用内内容片段，脚本按需引入 public/static/js/{app}/{controller}.js
     * @param string $template 内容模板（相对当前应用 view 目录），如 demo/index
     * @param array  $vars     模板变量
     * @param string $script   RequireJS 模块名，留空则按模板路径自动推导（如 shop/demo）
     * @return Response
     */
    protected function page(string $template, array $vars = [], string $script = ''): Response
    {
        $vars = array_merge($this->pageVars(), $vars);

        // 内容片段（始终位于当前应用 view 目录内）
        $vars['content'] = View::fetch($this->viewPath . $template . '.html', $vars);

        if ($script === '') {
            $script = $this->appName . '/' . str_replace('\\', '/', dirname($template));
            if ($script === $this->appName . '/') {
                $script = $this->appName . '/' . basename($template);
            }
        }
        $vars['page_script'] = $script;
        // 页面脚本按文件修改时间做版本号，避免浏览器缓存旧脚本
        $scriptFile = root_path() . 'public' . DIRECTORY_SEPARATOR . 'static' . DIRECTORY_SEPARATOR . 'js'
            . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $script) . '.js';
        $vars['asset_version'] = is_file($scriptFile)
            ? (string) filemtime($scriptFile)
            : (string) config('freeadmin.version');

        $shell = $this->viewPath . 'public/page.html';
        if (!is_file($shell)) {
            // 兜底：应用内没有外壳时，直接输出内容片段，保证页面不报错
            return Response::create($vars['content'], 'html');
        }
        return Response::create($shell, 'view')->assign($vars);
    }

    /**
     * 变量安全转 JSON（供视图 {|raw} 直接嵌入 <script>）
     * @param mixed $value
     * @return string
     */
    protected function jsonForView(mixed $value): string
    {
        $json = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (!is_string($json) || $json === '') {
            return $value instanceof \stdClass || is_array($value) ? '{}' : 'null';
        }
        // 防止 </script> 提前闭合
        return str_replace('</', '<\\/', $json);
    }

    /**
     * 独立页面公共变量
     * @return array
     */
    protected function pageVars(): array
    {
        $layoutService = new LayoutService($this->app);

        return [
            'app_name'    => $this->appName,
            'admin'       => $this->admin,
            'site_name'   => fa_config('site_name', 'FreeAdmin'),
            'site_logo'   => fa_config('site_logo', ''),
            'version'     => config('freeadmin.version'),
            'csrf_token'  => Session::get('__token__', ''),
            'page_title'  => '',
            'page_action' => (string) $this->request->action(),
            // 独立页面同样需要权限节点，供 FA.auth 控制按钮显隐
            'auth_nodes'  => $layoutService->authNodeJson($this->menuApp()),
            'pref'        => $layoutService->current(),
            // 演示模式标记（.env [APP] DEMO_MODE）
            'demo'        => (int) (bool) config('freeadmin.demo.enable', false),
        ];
    }

    /**
     * 菜单/权限展示的应用范围：总后台显示全部应用，业务应用只显示自身
     * @return string
     */
    protected function menuApp(): string
    {
        return $this->appName === 'admin' ? '' : $this->appName;
    }

    /**
     * 渲染弹窗/局部模板（不套布局，用于 iframe 之外的弹层页面）
     * @param string $template
     * @param array  $vars
     * @return Response
     */
    protected function fetch(string $template, array $vars = []): Response
    {
        $vars = array_merge([
            'admin'      => $this->admin,
            'app_name'   => $this->appName,
            'site_name'  => fa_config('site_name', 'FreeAdmin'),
            'csrf_token' => Session::get('__token__', ''),
        ], $vars);
        return Response::create($this->viewPath . $template . '.html', 'view')->assign($vars);
    }

    // ------------------------------------------------------------------
    // JSON 返回
    // ------------------------------------------------------------------

    /**
     * 成功返回
     * @param mixed  $data
     * @param string $msg
     * @return Response
     */
    protected function success(mixed $data = [], string $msg = '操作成功'): Response
    {
        return json(['code' => 0, 'msg' => $msg, 'data' => $data]);
    }

    /**
     * 失败返回
     * @param string $msg
     * @param int    $code
     * @param mixed  $data
     * @return Response
     */
    protected function error(string $msg = '操作失败', int $code = 1, mixed $data = []): Response
    {
        return json(['code' => $code, 'msg' => $msg, 'data' => $data]);
    }

    /**
     * Layui 表格数据返回
     * @param array  $list
     * @param int    $count
     * @param string $msg
     * @return Response
     */
    protected function table(array $list, int $count, string $msg = ''): Response
    {
        return json(['code' => 0, 'msg' => $msg, 'count' => $count, 'data' => $list]);
    }

    // ------------------------------------------------------------------
    // 参数与校验
    // ------------------------------------------------------------------

    /**
     * 分页参数
     * @return array{0:int,1:int} [page, limit]
     */
    protected function pageParam(): array
    {
        $page  = max(1, (int) $this->request->param('page', 1));
        // 单页上限 1000，防止恶意大分页拖库
        $limit = min(1000, max(1, (int) $this->request->param('limit', (int) fa_config('page_size', 20))));
        return [$page, $limit];
    }

    /**
     * 白名单方式接收参数
     * @param array $fields 字段名列表
     * @return array
     */
    protected function only(array $fields): array
    {
        $data = [];
        foreach ($fields as $field) {
            $value = $this->request->param($field, null);
            if ($value !== null) {
                $data[$field] = is_array($value) ? $value : trim((string) $value);
            }
        }
        return $data;
    }

    /**
     * 执行验证器
     * @param string $class 验证器类名（含命名空间）
     * @param array  $data  待验证数据
     * @param string $scene 场景
     * @return void 验证失败抛出 ApiException
     */
    protected function validate(string $class, array $data, string $scene = ''): void
    {
        if (!class_exists($class)) {
            throw new ApiException(500, '验证器不存在：' . $class);
        }
        /** @var Validate $validator */
        $validator = new $class();
        // unique 规则依赖 Db 对象（think-validate 不会自动注入）
        if (method_exists($validator, 'setDb')) {
            $validator->setDb($this->app->db);
        }
        if ($scene !== '') {
            $validator->scene($scene);
        }
        if (!$validator->check($data)) {
            throw new ApiException(422, (string) $validator->getError());
        }
    }

    // ------------------------------------------------------------------
    // 权限与登录态
    // ------------------------------------------------------------------

    /**
     * 当前管理员 ID
     */
    protected function adminId(): int
    {
        return (int) ($this->admin['id'] ?? 0);
    }

    /**
     * 是否超级管理员
     */
    protected function isSuper(): bool
    {
        return (int) ($this->admin['is_super'] ?? 0) === 1;
    }

    /**
     * 手动校验某个节点（用于非注解场景）
     * @param string $sign 节点标识 app/controller/action
     * @return void
     */
    protected function checkNode(string $sign): void
    {
        if ($this->isSuper()) {
            return;
        }
        if (empty($this->admin)) {
            throw new ApiException(401, '请先登录');
        }
        if (!\app\common\service\NodeService::adminHasNode($this->adminId(), strtolower($sign))) {
            throw new ApiException(403, '无操作权限');
        }
    }

    /**
     * 数据归属校验：非超管时要求记录属于当前管理员（用于详情/编辑/删除防越权）
     * @param array $row   数据行
     * @param string $field 归属字段
     * @return void
     */
    protected function assertOwner(array $row, string $field = 'admin_id'): void
    {
        if ($this->isSuper()) {
            return;
        }
        if (isset($row[$field]) && (int) $row[$field] !== $this->adminId()) {
            throw new ApiException(403, '无权操作该数据');
        }
    }

    /**
     * 批量 ID 解析（支持 id / ids[] / 逗号字符串），并做上限校验
     * @param int $limit
     * @return array<int>
     */
    protected function parseIds(int $limit = 100): array
    {
        $ids = $this->request->param('ids', null);
        if ($ids === null || $ids === '') {
            $single = $this->request->param('id', 0);
            $ids    = $single === 0 || $single === null || $single === '' ? [] : [$single];
        }
        if (is_string($ids)) {
            $ids = array_filter(explode(',', $ids), fn($v) => $v !== '');
        }
        $ids = array_values(array_unique(array_map('intval', (array) $ids)));
        if (count($ids) > $limit) {
            throw new ApiException(1, '批量操作数量不能超过 ' . $limit . ' 条');
        }
        return $ids;
    }

    /**
     * 取当前应用名
     */
    protected function appName(): string
    {
        return $this->appName;
    }

    /**
     * 事务包装，出现异常自动回滚
     * @param callable $callback
     * @return mixed
     */
    protected function transaction(callable $callback): mixed
    {
        return Db::transaction($callback);
    }
}
