<?php

declare(strict_types=1);

use AlfaSix\Alfakit\Actions\Action;
use AlfaSix\Alfakit\Forms\Components\TextInput;
use AlfaSix\Alfakit\Infolists\Components\TextEntry;
use AlfaSix\Alfakit\Support\Attributes;
use AlfaSix\Alfakit\Tables\Columns\ImageColumn;
use AlfaSix\Alfakit\Tables\Columns\TextColumn;

/*
 * `extra*Attributes($attributes, merge: true)` adds to earlier calls: `class` (and `style`)
 * are joined, other attributes are replaced by the later call.
 */

it('merges class and style and replaces other attributes', function (): void {
    expect(Attributes::merge(['class' => 'a b', 'style' => 'color: red', 'id' => 'x'], ['class' => 'b c', 'style' => 'margin: 0;', 'id' => 'y']))
        ->toBe(['class' => 'a b c', 'style' => 'color: red; margin: 0;', 'id' => 'y'])
        ->and(Attributes::merge(['class' => 'a'], ['class' => ['b' => true, 'c' => false]]))->toBe(['class' => 'a b'])
        ->and(Attributes::merge([], ['class' => 'a']))->toBe(['class' => 'a'])
        ->and(Attributes::merge(['class' => 'a'], ['data-x' => '1']))->toBe(['class' => 'a', 'data-x' => '1']);
});

it('merges class in every extra attributes helper', function (string $helper, Closure $make, Closure $read): void {
    $component = $make()->{$helper}(['class' => 'one', 'data-a' => '1'])->{$helper}(['class' => 'two', 'data-a' => '2'], merge: true);

    expect($read($component))->toMatchArray(['class' => 'one two', 'data-a' => '2']);

    // Without `merge` a call still replaces the earlier ones.
    $replaced = $make()->{$helper}(['class' => 'one'])->{$helper}(['class' => 'two']);

    expect($read($replaced)['class'])->toBe('two');
})->with([
    'extraEntryWrapperAttributes' => ['extraEntryWrapperAttributes', fn () => TextEntry::make('name'), fn (TextEntry $c): array => $c->getExtraEntryWrapperAttributes()],
    'extraAttributes' => ['extraAttributes', fn () => TextInput::make('name'), fn (TextInput $c): array => $c->getExtraAttributes()],
    'extraFieldWrapperAttributes' => ['extraFieldWrapperAttributes', fn () => TextInput::make('name'), fn (TextInput $c): array => $c->getExtraFieldWrapperAttributes()],
    'extraInputAttributes' => ['extraInputAttributes', fn () => TextInput::make('name'), fn (TextInput $c): array => $c->getExtraInputAttributes()],
    'extraImgAttributes' => ['extraImgAttributes', fn () => ImageColumn::make('avatar'), fn (ImageColumn $c): array => $c->getExtraImgAttributes()],
    'extraModalWindowAttributes' => ['extraModalWindowAttributes', fn () => Action::make('go'), fn (Action $c): array => $c->getExtraModalWindowAttributes()],
    'extraModalOverlayAttributes' => ['extraModalOverlayAttributes', fn () => Action::make('go'), fn (Action $c): array => $c->getExtraModalOverlayAttributes()],
]);

it('merges class in table cell and header attributes', function (): void {
    $column = TextColumn::make('name')
        ->extraHeaderAttributes(['class' => 'h1'])->extraHeaderAttributes(['class' => 'h2'], merge: true)
        ->extraCellAttributes(['class' => 'c1'])->extraCellAttributes(['class' => 'c2'], merge: true);

    expect($column->toSchema()['extraHeaderAttributes'])->toBe(['class' => 'h1 h2']);
});
