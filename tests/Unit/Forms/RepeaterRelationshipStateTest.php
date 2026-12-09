<?php

declare(strict_types=1);

use AlfaSix\Alfakit\Forms\Components\Repeater;
use AlfaSix\Alfakit\Forms\Components\TextInput;
use AlfaSix\Alfakit\Schemas\Components\Fieldset;
use AlfaSix\Alfakit\Tests\Fixtures\FormsMorph\Order;
use AlfaSix\Alfakit\Tests\Fixtures\FormsMorph\Product;
use AlfaSix\Alfakit\Tests\Fixtures\FormsMorph\Tables;
use AlfaSix\Alfakit\Tests\Fixtures\Models\Post;
use AlfaSix\Alfakit\Tests\Fixtures\Models\User;

/*
 * A relationship repeater sends the browser the state of its own item fields and the item
 * key, never the other columns of the related records (tokens, hashes, internal notes).
 */

it('sends only the item fields and key of a HasMany repeater to the browser', function (): void {
    $author = User::query()->create(['name' => 'Ada', 'email' => 'ada-repeater@example.com', 'password' => 'x']);
    $post = Post::query()->create(['title' => 'Hello', 'slug' => 'hello', 'author_id' => $author->id]);
    $comment = $post->comments()->create(['author_name' => 'secret-author-name', 'body' => 'Nice', 'sort' => 7]);

    $schema = schema([
        Repeater::make('comments')->relationship()->schema([TextInput::make('body')]),
    ], record: $post, operation: 'edit')->fill();

    $item = $schema->getRawState()['comments'][0];

    expect($item)->toBe(['id' => $comment->id, 'body' => 'Nice'])
        ->and(json_encode($schema->toSchema()))->not->toContain('secret-author-name');
});

it('keeps nested paths, hidden fields and data added by mutateRelationshipDataBeforeFillUsing for item fields only', function (): void {
    $author = User::query()->create(['name' => 'Ada', 'email' => 'ada-repeater2@example.com', 'password' => 'x']);
    $post = Post::query()->create(['title' => 'Hello', 'slug' => 'hello', 'author_id' => $author->id]);
    $comment = $post->comments()->create(['author_name' => 'Bob', 'body' => 'Nice']);
    $seen = null;

    $schema = schema([
        Repeater::make('comments')->relationship()
            ->mutateRelationshipDataBeforeFillUsing(function (array $data) use (&$seen): array {
                $seen = $data;

                return [...$data, 'shout' => strtoupper($data['body']), 'internal' => 'leak'];
            })
            ->schema([
                TextInput::make('author_name')->hidden(),
                TextInput::make('shout'),
                Fieldset::make('More')->schema([TextInput::make('body')]),
            ]),
    ], record: $post, operation: 'edit')->fill();

    $item = $schema->getRawState()['comments'][0];
    ksort($item);

    // The callback still receives every attribute.
    expect($seen)->toHaveKeys(['author_name', 'post_id', 'created_at'])
        ->and($item)->toBe(['author_name' => 'Bob', 'body' => 'Nice', 'id' => $comment->id, 'shout' => 'NICE']);
});

it('sends only the item fields and the related key of a BelongsToMany repeater', function (): void {
    Tables::create();
    $pen = Product::query()->create(['name' => 'Pen']);
    $order = Order::query()->create(['number' => 'A1']);
    $order->products()->attach([$pen->id => ['quantity' => 2, 'sort' => 0]]);

    $schema = schema([
        Repeater::make('products')->relationship()->orderColumn('sort')->schema([TextInput::make('quantity')]),
    ], record: $order, operation: 'edit')->fill();

    expect($schema->getRawState()['products'][0])->toEqual(['product_id' => $pen->id, 'quantity' => 2]);
});
