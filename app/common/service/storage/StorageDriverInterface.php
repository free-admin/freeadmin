<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 存储驱动接口
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\service\storage;

/**
 * 对象存储驱动
 * 约定：外部传入的 $key 为最终对象键（含存储前缀），各驱动自行拼装访问地址
 */
interface StorageDriverInterface
{
    /**
     * 驱动标识：local / oss / cos / qiniu
     * @return string
     */
    public function name(): string;

    /**
     * 相对路径 → 最终对象键（本地原样返回，云存储追加对象前缀）
     * @param string $relative 形如 admin/default/20261126/xxx.jpg
     * @return string
     */
    public function key(string $relative): string;

    /**
     * 上传本地临时文件到存储
     * @param string $localFile 本地文件绝对路径
     * @param string $key       最终对象键
     * @param string $mime      MIME 类型
     * @return void
     */
    public function put(string $localFile, string $key, string $mime): void;

    /**
     * 删除对象（不存在时静默忽略）
     * @param string $key 最终对象键
     * @return void
     */
    public function delete(string $key): void;

    /**
     * 对象访问地址
     * @param string $key 最终对象键
     * @return string
     */
    public function url(string $key): string;
}