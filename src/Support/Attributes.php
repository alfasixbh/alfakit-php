<?php

declare(strict_types=1);

namespace AlfaSix\Alfakit\Support;

use Illuminate\Support\Arr;

/**
 * Merging of the HTML attributes that `extra*Attributes($attributes, merge: true)` collects:
 * `class` is joined (duplicates dropped; an array is read like `@class`), `style` is joined
 * with `; `, any other attribute is replaced by the later value.
 */
final class Attributes
{
    /**
     * @param  array<array-key, mixed>  $attributes
     * @param  array<array-key, mixed>  $more
     * @return array<array-key, mixed>
     */
    public static function merge(array $attributes, array $more): array
    {
        foreach ($more as $name => $value) {
            $attributes[$name] = match (true) {
                $name === 'class' && isset($attributes['class']) => self::joinClasses($attributes['class'], $value),
                $name === 'class' && is_array($value) => Arr::toCssClasses($value),
                $name === 'style' && isset($attributes['style']) && is_string($attributes['style']) && is_string($value) => self::joinStyles($attributes['style'], $value),
                default => $value,
            };
        }

        return $attributes;
    }

    /**
     * Resolve a stack of attribute arrays (closures already evaluated) into one.
     *
     * @param  iterable<mixed>  $stack
     * @return array<array-key, mixed>
     */
    public static function mergeAll(iterable $stack): array
    {
        $attributes = [];

        foreach ($stack as $item) {
            if (is_array($item)) {
                $attributes = self::merge($attributes, $item);
            }
        }

        return $attributes;
    }

    private static function joinClasses(mixed $first, mixed $second): string
    {
        $classes = [];

        foreach ([$first, $second] as $value) {
            $value = is_array($value) ? Arr::toCssClasses($value) : (is_scalar($value) ? (string) $value : '');
            array_push($classes, ...preg_split('/\s+/', trim($value), -1, PREG_SPLIT_NO_EMPTY) ?: []);
        }

        return implode(' ', array_values(array_unique($classes)));
    }

    private static function joinStyles(string $first, string $second): string
    {
        $first = rtrim(trim($first), ';');

        return $first === '' ? trim($second) : ($second === '' ? $first : $first.'; '.trim($second));
    }
}
