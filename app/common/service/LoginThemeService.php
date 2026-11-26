<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 登录页风格服务
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\service;

/**
 * 登录页风格
 * 风格清单与素材文案全部来自 config/freeadmin.php 的 admin 段，
 * 本服务只负责「取值 → 白名单校验 → 回落 → 素材装配」，不保存任何状态。
 *
 * 每种风格是一份独立模板：app/admin/view/login/{style}.html，样式内联在模板里，
 * 互不共享、互不影响，增删风格不会波及其他页面。
 *
 * 风格来源优先级：URL 预览参数（需开启 login_style_preview） > .env 的 [ADMIN] LOGIN_STYLE > 默认风格
 */
class LoginThemeService
{
    /** 左右布局（左侧素材 + 右侧登录元素） */
    public const LAYOUT_SPLIT = 'split';

    /** 居中布局（素材精简为顶部品牌区） */
    public const LAYOUT_CENTER = 'center';

    /**
     * 支持的风格白名单
     * @return array
     */
    public static function styles(): array
    {
        $list = (array) config('freeadmin.admin.login_style_list', [self::LAYOUT_SPLIT]);
        $list = array_values(array_filter(array_map(static fn($v): string => trim((string) $v), $list), static fn(string $v): bool => $v !== ''));

        return $list === [] ? [self::LAYOUT_SPLIT] : $list;
    }

    /**
     * 默认风格（非法或漏配时回落到它）
     * @return string
     */
    public static function fallback(): string
    {
        $styles  = self::styles();
        $default = trim((string) config('freeadmin.admin.login_style_default', self::LAYOUT_SPLIT));

        return in_array($default, $styles, true) ? $default : $styles[0];
    }

    /**
     * 当前生效的登录页风格
     * @param string $query 请求携带的 style 参数（传空字符串表示不预览）
     * @return string
     */
    public static function current(string $query = ''): string
    {
        $style = trim((string) config('freeadmin.admin.login_style', ''));
        if (!in_array($style, self::styles(), true)) {
            $style = self::fallback();
        }

        // 预览开关关闭时，URL 参数一律无效（生产环境建议关闭）
        $query = trim($query);
        if ($query !== '' && (bool) config('freeadmin.admin.login_style_preview', true) && in_array($query, self::styles(), true)) {
            $style = $query;
        }

        return $style;
    }

    /**
     * 风格的展示信息（名称、布局、说明），供文档与调试使用
     * @param string $style
     * @return array{name:string,layout:string,desc:string}
     */
    public static function meta(string $style): array
    {
        $list = (array) config('freeadmin.admin.login_style_meta', []);

        return $list[$style] ?? ['name' => $style, 'layout' => self::detect($style), 'desc' => ''];
    }

    /**
     * 风格使用的布局结构
     * @param string $style
     * @return string split|center
     */
    public static function detect(string $style): string
    {
        $layout = trim((string) config('freeadmin.admin.login_material.' . $style . '.layout', ''));

        return $layout === self::LAYOUT_SPLIT ? self::LAYOUT_SPLIT : self::LAYOUT_CENTER;
    }

    /**
     * 装配素材（文案缺省回落 + 占位符替换）
     * @param string $style
     * @param array  $site 站点信息：site_name / site_desc / version
     * @return array
     */
    public static function material(string $style, array $site = []): array
    {
        $all      = (array) config('freeadmin.admin.login_material', []);
        $material = isset($all[$style]) && is_array($all[$style]) ? $all[$style] : [];
        $base     = self::defaults();

        // 缺字段用默认素材补齐，避免新增风格时漏配导致模板取不到变量
        $merged = $base;
        foreach ($material as $key => $value) {
            if ($value !== null && $value !== '') {
                $merged[$key] = $value;
            }
        }
        if (!is_array($merged['features'])) {
            $merged['features'] = [];
        }
        if (!is_array($merged['metrics'])) {
            $merged['metrics'] = [];
        }

        $merged['style']  = $style;
        $merged['layout'] = $merged['layout'] === self::LAYOUT_SPLIT ? self::LAYOUT_SPLIT : self::LAYOUT_CENTER;
        $merged['split']  = $merged['layout'] === self::LAYOUT_SPLIT;
        $merged['name']   = self::meta($style)['name'] ?? $style;

        // 居中布局没有左侧素材区，desc 无处安放：
        // 未单独配 notice 时，把 desc 作为表单下方的提示行，保证素材字段不白配
        if (!$merged['split'] && $merged['notice'] === '' && $merged['desc'] !== '') {
            $merged['notice'] = $merged['desc'];
        }

        $replace = [
            '{site}'    => (string) ($site['site_name'] ?? 'FreeAdmin'),
            '{version}' => (string) ($site['version'] ?? ''),
            '{year}'    => date('Y'),
        ];
        foreach ($replace as $search => $value) {
            if ($value === '') {
                continue;
            }
            array_walk_recursive($merged, static function (&$item) use ($search, $value): void {
                if (is_string($item)) {
                    $item = str_replace($search, $value, $item);
                }
            });
        }

        return $merged;
    }

    /**
     * 风格对应的独立模板（app/admin/view/login/{style}.html）
     * 文件缺失时依次回落到默认风格、split，避免新增风格漏建模板导致页面 500
     * @param string $style
     * @return string 形如 login/split
     */
    public static function template(string $style): string
    {
        $dir = app()->getAppPath() . 'view' . DIRECTORY_SEPARATOR . 'login' . DIRECTORY_SEPARATOR;

        $name = $style;
        if (!is_file($dir . $name . '.html')) {
            $name = self::fallback();
        }
        if (!is_file($dir . $name . '.html')) {
            $name = self::LAYOUT_SPLIT;
        }

        return 'login' . DIRECTORY_SEPARATOR . $name;
    }

    /**
     * 默认素材（任何风格缺配的字段都回落到这里）
     * @return array
     */
    protected static function defaults(): array
    {
        return [
            'layout'   => self::LAYOUT_CENTER,
            'badge'    => 'FreeAdmin',
            'headline' => '{site}',
            'slogan'   => '企业级后台管理系统',
            'desc'     => '安全、稳定、易扩展的后台管理平台。',
            'features' => [
                ['text' => '统一身份认证'],
                ['text' => '分级角色授权'],
                ['text' => '全程操作留痕'],
            ],
            'metrics'  => [],
            'title'    => '欢迎登录',
            'sub'      => '请使用管理员账号登录',
            'notice'   => '',
            'copyright'=> '© {year} {site}',
        ];
    }
}
