<?php

declare(strict_types=1);

namespace App\Modules\Settings\Domain;

use App\Modules\Identity\Domain\Permission;

/**
 * Who may change a setting or feature flag from the admin panel. "settings.manage" covers ordinary operational
 * values; anything with clinical, legal, financial or security weight needs more, and some keys are locked.
 */
enum ChangeRule: string
{
    /** Ordinary configuration: settings.manage. */
    case Operational = 'operational';
    /** Money and legal gates: settings.manage plus commission.approve (super admin). */
    case Restricted = 'restricted';
    /** Never from the panel. safety.* needs the Clinical Lead's sign-off (D-08), recorded through a change process. */
    case Locked = 'locked';

    public static function for(string $key): self
    {
        foreach (['safety.'] as $prefix) {
            if (str_starts_with($key, $prefix)) {
                return self::Locked;
            }
        }
        foreach (['refund.', 'withdrawals.', 'settlement.', 'payment.', 'break_glass.', 'professional_category.', 'booking.price_'] as $prefix) {
            if (str_starts_with($key, $prefix)) {
                return self::Restricted;
            }
        }

        return self::Operational;
    }

    /** @return list<Permission> every permission needed; empty when locked */
    public function permissions(): array
    {
        return match ($this) {
            self::Operational => [Permission::SettingsManage],
            self::Restricted => [Permission::SettingsManage, Permission::CommissionApprove],
            self::Locked => [],
        };
    }
}
