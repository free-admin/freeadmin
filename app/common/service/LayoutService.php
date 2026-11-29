<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 布局与菜单渲染服务
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\service;

use app\common\model\AdminPref;
use app\common\model\AuthNode;
use think\App;

/**
 * 布局服务
 * 职责：读取当前管理员个性化配置（布局/主题/折叠/多标签），输出菜单树与权限节点集合
 * 优先级：fa_admin_pref > config/freeadmin.php 默认值；未登录时使用系统默认
 */
class LayoutService
{
    /** @var App */
    protected App $app;

    public function __construct(App $app)
    {
        $this->app = $app;
    }

    /**
     * 当前管理员的布局配置
     * @return array{layout:string,theme:string,sidebar_theme:string,menu_collapse:int,tab_mode:int,tab_max:int,tab_radius:int,tab_icon:int,admin_id:int}
     */
    public function current(): array
    {
        $admin = fa_admin();
        if (empty($admin['id'])) {
            return $this->of(0);
        }
        return $this->of((int) $admin['id']);
    }

    /**
     * 指定管理员的布局配置（不依赖会话，API 应用与命令行使用）
     * @param int $adminId 0 表示未登录，返回默认值
     * @return array{layout:string,theme:string,sidebar_theme:string,menu_collapse:int,tab_mode:int,tab_max:int,tab_radius:int,tab_icon:int,admin_id:int}
     */
    public function of(int $adminId): array
    {
        $default = [
            'layout'        => (string) config('freeadmin.admin.default_layout', 'side'),
            'theme'         => (string) config('freeadmin.admin.default_theme', 'dark'),
            'sidebar_theme' => (string) config('freeadmin.admin.default_sidebar_theme', 'dark'),
            'menu_collapse' => 0,
            'tab_mode'      => (int) config('freeadmin.admin.default_tab_mode', 1),
            'tab_max'       => (int) config('freeadmin.admin.tab_max', 10),
            'tab_radius'    => (int) config('freeadmin.admin.default_tab_radius', 1),
            'tab_icon'      => (int) config('freeadmin.admin.default_tab_icon', 1),
            'admin_id'      => $adminId,
        ];

        if ($adminId <= 0) {
            return $this->normalize($default);
        }

        $pref  = AdminPref::findOrCreate($adminId);
        $extra = is_array($pref['extra']) ? $pref['extra'] : [];
        return $this->normalize([
            'layout'        => (string) $pref['layout'],
            'theme'         => (string) $pref['theme'],
            'sidebar_theme' => (string) $pref['sidebar_theme'],
            'menu_collapse' => (int) $pref['menu_collapse'],
            'tab_mode'      => (int) ($pref['tab_mode'] ?? 1),
            'tab_max'       => (int) ($extra['tab_max'] ?? $default['tab_max']),
            'tab_radius'    => (int) ($extra['tab_radius'] ?? $default['tab_radius']),
            'tab_icon'      => (int) ($extra['tab_icon'] ?? $default['tab_icon']),
            'admin_id'      => $adminId,
        ]);
    }

    /**
     * 合法性归一：布局/主题非法时回退默认值（文档 6.3 规则 5）
     * @param array $pref
     * @return array
     */
    protected function normalize(array $pref): array
    {
        $layouts = (array) config('freeadmin.admin.layout_list', ['side']);
        if (!in_array($pref['layout'], $layouts, true)) {
            $pref['layout'] = (string) $layouts[0];
        }
        $themes = (array) config('freeadmin.admin.theme_list', ['default']);
        if (!in_array($pref['theme'], $themes, true)) {
            $pref['theme'] = (string) $themes[0];
        }
        if (!in_array($pref['sidebar_theme'], $themes, true)) {
            $pref['sidebar_theme'] = (string) $themes[0];
        }
        $pref['menu_collapse'] = (int) $pref['menu_collapse'] === 1 ? 1 : 0;
        $pref['tab_mode']      = (int) $pref['tab_mode'] === 1 ? 1 : 0;
        // 标签页上限：限制在 1-30，非法值回落系统默认
        $tabMax = (int) ($pref['tab_max'] ?? 0);
        $pref['tab_max'] = $tabMax >= 1 && $tabMax <= 30
            ? $tabMax
            : (int) config('freeadmin.admin.tab_max', 10);
        // 标签页圆角 / 图标：仅 0/1 两态
        $pref['tab_radius'] = (int) ($pref['tab_radius'] ?? 1) === 1 ? 1 : 0;
        $pref['tab_icon']   = (int) ($pref['tab_icon'] ?? 1) === 1 ? 1 : 0;
        return $pref;
    }

    /**
     * 保存个性化配置（按 admin_id 唯一 Upsert）
     * @param int   $adminId
     * @param array $data layout/theme/sidebar_theme/menu_collapse/tab_mode/tab_max/tab_radius/tab_icon
     * @return array 保存后的配置
     */
    public function save(int $adminId, array $data): array
    {
        $pref    = AdminPref::findOrCreate($adminId);
        $allow   = [
            'layout', 'theme', 'sidebar_theme', 'menu_collapse', 'tab_mode',
        ];
        $layouts = (array) config('freeadmin.admin.layout_list', ['side']);
        $themes  = (array) config('freeadmin.admin.theme_list', ['default']);
        $save    = [];
        foreach ($allow as $field) {
            if (!array_key_exists($field, $data)) {
                continue;
            }
            if ($field === 'layout' || $field === 'theme' || $field === 'sidebar_theme') {
                $value = strtolower(trim((string) $data[$field]));
                // 白名单外的值不入库，保留原有配置（防止脏数据持久化）
                if (!in_array($value, $field === 'layout' ? $layouts : $themes, true)) {
                    continue;
                }
                $save[$field] = $value;
                continue;
            }
            $save[$field] = (int) $data[$field] === 1 ? 1 : 0;
        }
        // 标签页上限 / 圆角 / 图标存 extra JSON
        $extra = is_array($pref['extra']) ? $pref['extra'] : [];
        $extraDirty = false;
        if (array_key_exists('tab_max', $data)) {
            $extra['tab_max'] = max(1, min(30, (int) $data['tab_max']));
            $extraDirty = true;
        }
        if (array_key_exists('tab_radius', $data)) {
            $extra['tab_radius'] = (int) $data['tab_radius'] === 1 ? 1 : 0;
            $extraDirty = true;
        }
        if (array_key_exists('tab_icon', $data)) {
            $extra['tab_icon'] = (int) $data['tab_icon'] === 1 ? 1 : 0;
            $extraDirty = true;
        }
        if ($extraDirty) {
            $save['extra'] = $extra;
        }
        if ($save !== []) {
            $pref->save($save);
        }
        return $this->current();
    }

    /**
     * 侧边菜单树（按当前管理员权限过滤）
     * @param string $app 指定应用，空为全部
     * @return array
     */
    public function menus(string $app = ''): array
    {
        $admin = fa_admin();
        if (empty($admin['id'])) {
            return [];
        }
        return MenuService::menuTree((int) $admin['id'], (int) ($admin['is_super'] ?? 0) === 1, $app);
    }

    /**
     * 顶部一级菜单（side_top / top / mixed 布局使用）
     * @param string $app 指定应用，空为全部
     * @return array
     */
    public function topMenus(string $app = ''): array
    {
        $menus = $this->menus($app);
        $top   = [];
        foreach ($menus as $menu) {
            // 控制台（后台首页）只作为标签栏首位的固定标签，不进入顶部一级菜单
            $sign = strtolower((string) ($menu['node_sign'] ?? ''));
            if ($sign === 'admin/index/console' || preg_match('#/index/console$#', trim((string) ($menu['url'] ?? '')))) {
                continue;
            }
            $top[] = [
                'id'       => (int) $menu['id'],
                'title'    => (string) $menu['title'],
                'icon'     => (string) $menu['icon'],
                'url'      => (string) $menu['url'],
                'type'     => (int) $menu['type'],
                'children' => $menu['children'] ?? [],
            ];
        }
        return $top;
    }

    /**
     * 当前管理员可用节点 JSON（前端 FA.auth 按钮显隐依据）
     * 超管输出 ["*"]，前端识别通配
     * @param string $app 指定应用，空为全部应用
     * @return string
     */
    public function authNodeJson(string $app = ''): string
    {
        $admin = fa_admin();
        if (empty($admin['id'])) {
            return '[]';
        }
        if ((int) ($admin['is_super'] ?? 0) === 1) {
            return json_encode(['*'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
        // 独立权限应用：节点由应用自己的角色表授权，需按应用独立换算
        if ($app !== '' && AppProfile::independent($app)) {
            $ids   = AppAuthService::nodeIds($app, (int) $admin['id']);
            $signs = $ids === [] ? [] : AuthNode::whereIn('id', $ids)->where('status', '=', 1)->column('sign');
            return json_encode(array_values(array_unique(array_map('strval', $signs))), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
        $signs = array_column(NodeService::adminNodeList((int) $admin['id'], $app), 'sign');
        return json_encode(array_values(array_unique($signs)), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /**
     * 布局可选数据（供布局设置页）
     * @return array{layouts:array,themes:array,preview:array,tab_max:int}
     */
    public function options(): array
    {
        $layouts = [];
        $preview = (array) config('freeadmin.layout_preview', []);
        foreach ((array) config('freeadmin.admin.layout_list', ['side']) as $key) {
            $layouts[] = [
                'name'  => (string) $key,
                'title' => (string) match ((string) $key) {
                    'side'     => '仅侧边菜单（经典）',
                    'side_top' => '顶部一级 + 左侧二级（推荐）',
                    'top'      => '仅顶部菜单',
                    'mixed'    => '混合（左侧一级 + 顶部二级）',
                    default    => (string) $key,
                },
                'preview' => (string) ($preview[$key] ?? ''),
            ];
        }
        $themes = [];
        foreach ((array) config('freeadmin.admin.theme_list', ['default']) as $key) {
            $themes[] = [
                'name'  => (string) $key,
                'title' => (string) match ((string) $key) {
                    'default' => '浅色（白天）',
                    'dark'    => '深色（黑夜）',
                    'blue'    => '蓝色（浅色）',
                    'green'   => '绿色（浅色）',
                    default    => (string) $key,
                },
            ];
        }
        return [
            'layouts'       => $layouts,
            'themes'        => $themes,
            'preview'       => $preview,
            'tab_max'       => (int) config('freeadmin.admin.tab_max', 10),
            'tab_max_list'  => [5, 8, 10, 15, 20, 30],
        ];
    }
}
