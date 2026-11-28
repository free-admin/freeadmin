<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 系统配置控制器
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\admin\controller;

use app\admin\validate\ConfigGroupValidate;
use app\admin\validate\ConfigValidate;
use app\common\attribute\AuthNode;
use app\common\base\BaseAdminController;
use app\common\model\Config as ConfigModel;
use app\common\model\ConfigGroup;
use app\common\service\ConfigService;
use app\common\service\TrashService;
use think\App;
use think\Response;

/**
 * 系统配置管理
 * 分组表单批量保存走 ConfigService::save；secret 类型沿用 enc: 前缀密文存储
 */
class Config extends BaseAdminController
{
    /** @var ConfigModel */
    protected ConfigModel $model;

    /** 表单可提交字段 */
    protected const FORM_FIELDS = ['group_id', 'code', 'title', 'type', 'value', 'options', 'tip', 'sort'];

    /**
     * 配置项按驱动条件显示：code => [控制字段, 显示值...]
     * 页面只展示当前选中驱动对应的参数，避免所有厂商配置平铺
     */
    protected const SHOW_WHEN = [
        // 短信：选择哪个厂商才显示对应参数（签名由阿里云/腾讯云/华为云共用）
        'sms_sign'               => ['sms_driver', ['aliyun', 'tencent', 'huawei']],
        'sms_aliyun_key'         => ['sms_driver', ['aliyun']],
        'sms_aliyun_secret'      => ['sms_driver', ['aliyun']],
        'sms_aliyun_region'      => ['sms_driver', ['aliyun']],
        'sms_tencent_app_id'     => ['sms_driver', ['tencent']],
        'sms_tencent_secret_id'  => ['sms_driver', ['tencent']],
        'sms_tencent_secret_key' => ['sms_driver', ['tencent']],
        'sms_tencent_region'     => ['sms_driver', ['tencent']],
        'sms_huawei_app_key'     => ['sms_driver', ['huawei']],
        'sms_huawei_app_secret'  => ['sms_driver', ['huawei']],
        'sms_huawei_channel'     => ['sms_driver', ['huawei']],
        'sms_huawei_endpoint'    => ['sms_driver', ['huawei']],
        'sms_jd_access_key'      => ['sms_driver', ['jd']],
        'sms_jd_secret_key'      => ['sms_driver', ['jd']],
        'sms_jd_sign_id'         => ['sms_driver', ['jd']],
        'sms_jd_region'          => ['sms_driver', ['jd']],
        'sms_nowapi_appkey'      => ['sms_driver', ['nowapi']],
        'sms_nowapi_sign'        => ['sms_driver', ['nowapi']],
        // 存储：选择哪个厂商才显示对应参数，对象前缀/HTTPS 为云端共用
        'oss_endpoint'           => ['storage_driver', ['oss']],
        'oss_bucket'             => ['storage_driver', ['oss']],
        'oss_access_key'         => ['storage_driver', ['oss']],
        'oss_secret'             => ['storage_driver', ['oss']],
        'oss_domain'             => ['storage_driver', ['oss']],
        'cos_bucket'             => ['storage_driver', ['cos']],
        'cos_region'             => ['storage_driver', ['cos']],
        'cos_secret_id'          => ['storage_driver', ['cos']],
        'cos_secret_key'         => ['storage_driver', ['cos']],
        'cos_domain'             => ['storage_driver', ['cos']],
        'qiniu_bucket'           => ['storage_driver', ['qiniu']],
        'qiniu_access_key'       => ['storage_driver', ['qiniu']],
        'qiniu_secret_key'       => ['storage_driver', ['qiniu']],
        'qiniu_domain'           => ['storage_driver', ['qiniu']],
        'oss_prefix'             => ['storage_driver', ['oss', 'cos', 'qiniu']],
        'oss_ssl'                => ['storage_driver', ['oss', 'cos', 'qiniu']],
    ];

    /**
     * 构造函数
     * @param App $app
     */
    public function __construct(App $app)
    {
        parent::__construct($app);
        $this->model = new ConfigModel();
    }

    /**
     * 配置分组页（左侧分组导航 + 右侧分组表单）
     * @return Response
     */
    #[AuthNode(title: '系统配置', module: '系统管理', menu: true)]
    public function index(): Response
    {
        $groups    = ConfigService::groups();
        $groupCode = trim((string) $this->request->param('group', ''));
        if ($groupCode === '' && $groups !== []) {
            $groupCode = (string) $groups[0]['code'];
        }

        $items = [];
        foreach ($groups as $group) {
            if ((string) $group['code'] !== $groupCode) {
                continue;
            }
            // sort 升序：驱动选择项排在最前，厂商参数依次展示
            $items = ConfigModel::where('group_id', '=', (int) $group['id'])
                ->order('sort asc,id asc')->select()->toArray();
            foreach ($items as &$item) {
                if ((string) $item['type'] === 'secret') {
                    // 敏感项存的是密文，列表页不回显
                    $item['is_secret'] = 1;
                    $item['value']     = '';
                } else {
                    $item['is_secret'] = 0;
                }
                // 模型读取器已将 options 转为数组，此处同时给出数组与 JSON 文本
                $raw                 = $item['options'] ?? '';
                $item['options_arr'] = is_array($raw) ? $raw : fa_json_decode((string) $raw);
                $item['options']     = is_array($raw) ? (string) json_encode($raw, JSON_UNESCAPED_UNICODE) : (string) $raw;
                $item['value_raw']   = (string) ($item['value'] ?? '');
                // 驱动条件显示：选择对应驱动时才展示该厂商参数
                $rule              = self::SHOW_WHEN[(string) $item['code']] ?? null;
                $item['show_when'] = $rule === null ? '' : $rule[0] . ':' . implode(',', $rule[1]);
                // 服务端先按当前驱动值隐藏不匹配项，避免脚本未加载时平铺展示
                $current              = $rule === null ? '' : (string) ConfigService::get($rule[0], '');
                $item['show_visible'] = $rule === null || in_array($current, $rule[1], true);
            }
            unset($item);
            break;
        }

        return $this->page('config/index', [
            'page_title' => '系统配置',
            'groups'     => $groups,
            'group'      => $groupCode,
            'items'      => $items,
        ]);
    }

    /**
     * 保存当前分组的配置
     * @return Response
     */
    #[AuthNode(title: '保存配置', module: '系统管理')]
    public function save(): Response
    {
        $groupCode = trim((string) $this->request->param('group', ''));
        if ($groupCode === '') {
            return $this->error('请指定配置分组');
        }
        $group = ConfigGroup::where('code', '=', $groupCode)->find();
        if ($group === null) {
            return $this->error('配置分组不存在');
        }

        $rows  = ConfigModel::where('group_id', '=', (int) $group['id'])->select();
        $data  = [];
        $types = [];
        foreach ($rows as $row) {
            $code  = (string) $row['code'];
            $type  = (string) $row['type'];
            $value = $this->request->param($code, null);
            if ($value === null) {
                // 开关与复选未提交时视为关闭 / 空
                if (in_array($type, ['switch', 'checkbox'], true)) {
                    $value = '';
                } else {
                    continue;
                }
            }
            if ($type === 'secret' && (string) $value === '') {
                // 敏感项留空表示不修改
                continue;
            }
            $data[$code]  = is_array($value) ? $value : (string) $value;
            $types[$code] = $type;
        }

        ConfigService::save($data, $types);

        return $this->success([], '配置已保存');
    }

    /**
     * 配置分组管理（GET 列表 / POST 增删改）
     * @return Response
     */
    #[AuthNode(title: '配置分组', module: '系统管理')]
    public function group(): Response
    {
        if ($this->request->isPost()) {
            return $this->saveGroup();
        }
        if (!$this->request->isAjax()) {
            return $this->page('config/group', ['page_title' => '配置分组']);
        }
        [$page, $limit] = $this->pageParam();
        $count = ConfigGroup::count();
        $list  = ConfigGroup::order('sort desc,id asc')->page($page, $limit)->select()->toArray();
        foreach ($list as &$row) {
            $row['config_count'] = ConfigModel::where('group_id', '=', (int) $row['id'])->count();
        }
        unset($row);

        return $this->table($list, $count);
    }

    /**
     * 新增配置项
     * @return Response
     */
    #[AuthNode(title: '新增配置', module: '系统管理')]
    public function add(): Response
    {
        if (!$this->request->isPost()) {
            return $this->page('config/add', [
                'page_title' => '新增配置',
                'groups'     => ConfigService::groups(),
            ]);
        }
        $data = $this->only(self::FORM_FIELDS);
        $this->validate(ConfigValidate::class, $data, 'add');
        if ((string) $data['type'] === 'secret') {
            $data['value'] = self::secretStore((string) ($data['value'] ?? ''));
        }

        $model = new ConfigModel();
        $model->save($data);
        ConfigService::clearCache();

        return $this->success(['id' => (int) $model->id], '新增成功');
    }

    /**
     * 编辑配置项
     * @return Response
     */
    #[AuthNode(title: '编辑配置', module: '系统管理')]
    public function edit(): Response
    {
        $id  = (int) $this->request->param('id', 0);
        $row = ConfigModel::find($id);
        if ($row === null) {
            return $this->error('配置项不存在');
        }
        if (!$this->request->isPost()) {
            $data = $row->toArray();
            if ((string) $data['type'] === 'secret') {
                $data['value'] = self::secretPlain((string) $data['value']);
            }
            // 视图直接回显，统一转字符串避免 null 传给过滤函数
            $data['value']   = (string) ($data['value'] ?? '');
            $data['options'] = is_array($data['options'] ?? null)
                ? (string) json_encode($data['options'], JSON_UNESCAPED_UNICODE)
                : (string) ($data['options'] ?? '');
            $data['tip']     = (string) ($data['tip'] ?? '');
            return $this->page('config/edit', [
                'page_title' => '编辑配置',
                'row'        => $data,
                'groups'     => ConfigService::groups(),
            ]);
        }

        $data = $this->only(self::FORM_FIELDS);
        $this->validate(ConfigValidate::class, array_merge($data, ['id' => $id]), 'edit');
        if ((string) ($data['type'] ?? $row['type']) === 'secret') {
            $data['value'] = self::secretStore((string) ($data['value'] ?? ''));
        }
        $row->save($data);
        ConfigService::clearCache();

        return $this->success(['id' => $id], '保存成功');
    }

    /**
     * 删除配置项
     * @return Response
     */
    #[AuthNode(title: '删除配置', module: '系统管理')]
    public function delete(): Response
    {
        $ids = $this->parseIds();
        if ($ids === []) {
            return $this->error('请选择要删除的配置项');
        }
        $rows  = ConfigModel::whereIn('id', $ids)->select();
        $count = 0;
        foreach ($rows as $row) {
            TrashService::delete('config', $row, (int) $row['id'], 'admin');
            $count++;
        }
        ConfigService::clearCache();

        return $this->success(['count' => $count], '已删除 ' . $count . ' 项配置');
    }

    /**
     * 敏感配置入库（沿用 ConfigService::getSecret 的 enc: 前缀约定）
     * @param string $plain
     * @return string
     */
    protected static function secretStore(string $plain): string
    {
        return $plain === '' ? '' : 'enc:' . fa_encrypt($plain);
    }

    /**
     * 敏感配置回显解密
     * @param string $stored
     * @return string
     */
    protected static function secretPlain(string $stored): string
    {
        if (!str_starts_with($stored, 'enc:')) {
            return '';
        }
        try {
            return fa_decrypt(substr($stored, 4));
        } catch (\Throwable $e) {
            return '';
        }
    }

    /**
     * 分组新增 / 编辑 / 删除
     * @return Response
     */
    protected function saveGroup(): Response
    {
        $op = (string) $this->request->param('op', 'save');
        $id = (int) $this->request->param('id', 0);

        if ($op === 'delete') {
            if ($id <= 0) {
                return $this->error('请选择要删除的分组');
            }
            if (ConfigModel::where('group_id', '=', $id)->count() > 0) {
                return $this->error('该分组下仍有配置项，无法删除');
            }
            $row = ConfigGroup::find($id);
            if ($row === null) {
                return $this->error('分组不存在');
            }
            TrashService::delete('config_group', $row, $id, 'admin');
            ConfigService::clearCache();

            return $this->success([], '已删除');
        }

        $data = $this->only(['name', 'code', 'icon', 'sort']);
        if ($id > 0) {
            $row = ConfigGroup::find($id);
            if ($row === null) {
                return $this->error('分组不存在');
            }
            $this->validate(ConfigGroupValidate::class, array_merge($data, ['id' => $id]), 'edit');
            $row->save($data);
        } else {
            $this->validate(ConfigGroupValidate::class, $data, 'add');
            $row = new ConfigGroup();
            $row->save($data);
        }
        ConfigService::clearCache();

        return $this->success(['id' => (int) $row->id], '保存成功');
    }
}
