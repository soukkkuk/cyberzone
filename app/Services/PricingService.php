<?php

namespace App\Services;

use App\Support\PlanType;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class PricingService
{
    /**
     * Bảng giá đang có hiệu lực vào một ngày:
     * với mỗi (loại máy, loại gói) lấy phiên bản giá mới nhất có effective_from <= ngày đó.
     * Nhờ vậy đổi giá chỉ cần thêm dòng mới, giá cũ vẫn còn để đối chiếu.
     */
    public function currentPlans(?string $date = null): Collection
    {
        $date ??= today()->toDateString();

        return DB::table('pricing_plans as p')
            ->join('computer_types as t', 't.id', '=', 'p.computer_type_id')
            ->where('p.is_active', 1)
            ->where('p.effective_from', '<=', $date)
            ->where(fn ($q) => $q->whereNull('p.effective_to')->orWhere('p.effective_to', '>=', $date))
            ->orderBy('t.id')
            ->orderByDesc('p.effective_from')
            ->get(['p.id', 'p.computer_type_id', 'p.plan_type', 'p.price', 'p.window_start', 'p.window_end',
                't.code as type_code', 't.name as type_name', 't.description as type_description'])
            ->unique(fn ($row) => $row->computer_type_id.'-'.$row->plan_type)
            ->values();
    }

    /** Thời lượng mỗi combo (phút), cấu hình trong system_settings. */
    public function comboMinutes(): int
    {
        return (int) (DB::table('system_settings')->where('setting_key', 'COMBO_DURATION_MINUTES')->value('setting_value') ?: 180);
    }

    /**
     * Bảng giá đang có hiệu lực, thêm cho mỗi combo:
     *  - last_start: giờ muộn nhất còn bắt đầu được (để chơi trọn combo trong khung)
     *  - available: có thể bắt đầu ngay lúc $at hay không (Hourly luôn được)
     */
    public function plansWithAvailability(?CarbonInterface $at = null): Collection
    {
        $time = ($at ?? now())->format('H:i:s');
        $duration = $this->comboMinutes();

        return $this->currentPlans()
            ->sortBy(fn ($p) => array_search($p->plan_type, PlanType::ORDER))
            ->each(function ($p) use ($time, $duration) {
                if ($p->plan_type === 'Hourly') {
                    $p->available = true;
                    $p->last_start = null;

                    return;
                }
                $p->available = $this->comboFits($time, $p->window_start, $p->window_end, $duration);
                $p->last_start = $this->addMinutes($p->window_end, -$duration);
            })
            ->values();
    }

    /** Các gói của một loại máy, kèm cờ "available". */
    public function plansForType(int $computerTypeId, ?CarbonInterface $at = null): Collection
    {
        return $this->plansWithAvailability($at)->where('computer_type_id', $computerTypeId)->values();
    }

    /**
     * Combo dài $duration phút bắt đầu lúc $time có nằm TRỌN trong khung [start, end) không.
     * Đổi mọi mốc giờ ra "số phút tính từ đầu khung" nên khung qua nửa đêm (18:00 -> 06:00) cũng đúng.
     * Ví dụ khung 06:00-18:00 dài 720 phút, combo 180 phút: bắt đầu được khi 0 <= offset <= 540 (06:00-15:00).
     */
    public function comboFits(string $time, string $start, string $end, int $duration): bool
    {
        $length = $this->minutesBetween($start, $end) ?: 1440;
        $offset = $this->minutesBetween($start, $time);

        return $offset + $duration <= $length;
    }

    /** Số phút từ $from đến $to theo vòng 24 giờ (0..1439). */
    private function minutesBetween(string $from, string $to): int
    {
        $toMin = fn (string $t) => (int) substr($t, 0, 2) * 60 + (int) substr($t, 3, 2);

        return (($toMin($to) - $toMin($from)) % 1440 + 1440) % 1440;
    }

    private function addMinutes(string $time, int $minutes): string
    {
        $total = (((int) substr($time, 0, 2) * 60 + (int) substr($time, 3, 2) + $minutes) % 1440 + 1440) % 1440;

        return sprintf('%02d:%02d', intdiv($total, 60), $total % 60);
    }
}
