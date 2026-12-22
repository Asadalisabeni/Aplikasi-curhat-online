<?php

declare(strict_types=1);

namespace App\Modules\Professional\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property string $code
 * @property string $name_id
 * @property string $name_en
 * @property bool $is_active
 */
final class Specialization extends Model
{
    protected $primaryKey = 'code';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function name(string $locale): string
    {
        return $locale === 'en' ? $this->name_en : $this->name_id;
    }
}
