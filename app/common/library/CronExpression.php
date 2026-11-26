<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin cron 表达式解析（5 段：分 时 日 月 周）
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\library;

/**
 * cron 表达式
 * 支持 *、数字、区间 a-b、步长 /n、列表 a,b,c 及其组合
 * 周：0=周日 … 6=周六
 */
class CronExpression
{
    /** @var array<int,bool> 分钟集合 0-59 */
    protected array $minutes = [];

    /** @var array<int,bool> 小时集合 0-23 */
    protected array $hours = [];

    /** @var array<int,bool> 日期集合 1-31 */
    protected array $days = [];

    /** @var array<int,bool> 月份集合 1-12 */
    protected array $months = [];

    /** @var array<int,bool> 星期集合 0-6 */
    protected array $weeks = [];

    /** 日字段是否为 * （决定日/周匹配语义） */
    protected bool $daysAny = false;

    /** 周字段是否为 * */
    protected bool $weeksAny = false;

    /**
     * 校验表达式是否合法
     * @param string $expression
     * @return bool
     */
    public static function isValid(string $expression): bool
    {
        try {
            new self($expression);
            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * @param string $expression 如 "*\/5 * * * *"
     * @throws \InvalidArgumentException
     */
    public function __construct(string $expression)
    {
        $parts = preg_split('/\s+/', trim($expression)) ?: [];
        if (count($parts) !== 5) {
            throw new \InvalidArgumentException('cron 表达式必须为 5 段：分 时 日 月 周');
        }
        $this->minutes = $this->parse($parts[0], 0, 59);
        $this->hours   = $this->parse($parts[1], 0, 23);
        $this->days    = $this->parse($parts[2], 1, 31);
        $this->months  = $this->parse($parts[3], 1, 12);
        $this->weeks   = $this->parse($parts[4], 0, 6);
        $this->daysAny  = str_starts_with($parts[2], '*');
        $this->weeksAny = str_starts_with($parts[4], '*');
    }

    /**
     * 解析单段为允许值集合
     * @param string $field
     * @param int    $min
     * @param int    $max
     * @return array<int,bool>
     * @throws \InvalidArgumentException
     */
    protected function parse(string $field, int $min, int $max): array
    {
        $set = [];
        foreach (explode(',', $field) as $item) {
            $item = trim($item);
            if ($item === '') {
                throw new \InvalidArgumentException('cron 字段不能为空');
            }
            $step = 1;
            if (str_contains($item, '/')) {
                [$item, $stepText] = explode('/', $item, 2);
                if (!ctype_digit($stepText) || (int) $stepText <= 0) {
                    throw new \InvalidArgumentException('cron 步长必须是正整数');
                }
                $step = (int) $stepText;
            }
            if ($item === '*') {
                $start = $min;
                $end   = $max;
            } elseif (str_contains($item, '-')) {
                [$startText, $endText] = explode('-', $item, 2);
                if (!ctype_digit($startText) || !ctype_digit($endText)) {
                    throw new \InvalidArgumentException('cron 区间必须是数字');
                }
                $start = (int) $startText;
                $end   = (int) $endText;
            } else {
                if (!ctype_digit($item)) {
                    throw new \InvalidArgumentException('cron 字段含非法字符：' . $item);
                }
                $start = $end = (int) $item;
            }
            if ($start < $min || $end > $max || $start > $end) {
                throw new \InvalidArgumentException('cron 字段超出范围：' . $item);
            }
            for ($i = $start; $i <= $end; $i += $step) {
                $set[$i] = true;
            }
        }

        return $set;
    }

    /**
     * 计算下一次执行时间戳（最多向后查找 4 年，兼容闰日表达式）
     * @param int $from 基准时间，默认当前时间
     * @return int 0 表示一年内不会执行
     */
    public function nextRun(int $from = 0): int
    {
        $from  = $from > 0 ? $from : time();
        $ts    = (int) (floor($from / 60) * 60) + 60;
        $limit = $ts + 1461 * 86400;

        while ($ts < $limit) {
            $t = getdate($ts);
            if (!isset($this->months[$t['mon']])) {
                $ts = (int) mktime(0, 0, 0, $t['mon'] + 1, 1, $t['year']);
                continue;
            }
            // 标准 cron 语义：日/周均受限时取并集；一方为 * 时只校验另一方
            if ($this->daysAny && $this->weeksAny) {
                $dayMatch = true;
            } elseif ($this->daysAny) {
                $dayMatch = isset($this->weeks[$t['wday']]);
            } elseif ($this->weeksAny) {
                $dayMatch = isset($this->days[$t['mday']]);
            } else {
                $dayMatch = isset($this->days[$t['mday']]) || isset($this->weeks[$t['wday']]);
            }
            if (!$dayMatch) {
                $ts = (int) mktime(0, 0, 0, $t['mon'], $t['mday'] + 1, $t['year']);
                continue;
            }
            if (!isset($this->hours[$t['hours']])) {
                $ts = (int) mktime($t['hours'] + 1, 0, 0, $t['mon'], $t['mday'], $t['year']);
                continue;
            }
            if (!isset($this->minutes[$t['minutes']])) {
                $ts += 60;
                continue;
            }

            return $ts;
        }

        return 0;
    }
}