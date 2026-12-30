<?php

declare(strict_types=1);

namespace App\Http\Api\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

final class UniqueSlug
{
    private const int MAXIMUM_LENGTH = 60;

    /**
     * @template TModel of Model
     *
     * @param  HasMany<TModel, covariant Model>  $siblings
     */
    public static function for(string $name, HasMany $siblings, string $fallback): string
    {
        $base = Str::limit(Str::slug($name), self::MAXIMUM_LENGTH, '');

        if ($base === '') {
            $base = $fallback;
        }

        $taken = $siblings->where('slug', 'like', "{$base}%")->pluck('slug')->all();
        $slug = $base;
        $number = 2;

        while (in_array($slug, $taken, true)) {
            $slug = "{$base}-{$number}";
            $number++;
        }

        return $slug;
    }
}
