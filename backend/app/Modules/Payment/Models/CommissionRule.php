<?php

declare(strict_types=1);

namespace App\Modules\Payment\Models;

use App\Modules\Payment\Domain\CommissionRuleStatus;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $country_code
 * @property string|null $category_code
 * @property int $commission_bps
 * @property Carbon $effective_from
 * @property CommissionRuleStatus $status
 * @property string|null $reason
 * @property string|null $proposed_by
 * @property string|null $decided_by
 * @property Carbon|null $decided_at
 */
final class CommissionRule extends Model
{
    use HasUuids;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'status' => CommissionRuleStatus::class,
            'commission_bps' => 'integer',
            'effective_from' => 'datetime',
            'decided_at' => 'datetime',
        ];
    }
}
