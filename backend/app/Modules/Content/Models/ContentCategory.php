<?php

declare(strict_types=1);

namespace App\Modules\Content\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $slug
 * @property array<string, string> $names
 * @property int $sort
 * @property bool $active
 */
final class ContentCategory extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['names' => 'array', 'active' => 'boolean'];
    }

    public function name(string $locale): string
    {
        return $this->names[$locale] ?? $this->names['id'] ?? $this->slug;
    }
}
