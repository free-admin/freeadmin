<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin AES-256-CBC 加解密实现类（兼容入口，实现见 AesCrypto）
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\library\crypt;

/**
 * Aes：历史类名，保持向后兼容
 * 实际算法实现已迁移至 AesCrypto，本项目加解密统一使用 AesCrypto
 */
class Aes extends AesCrypto
{
}