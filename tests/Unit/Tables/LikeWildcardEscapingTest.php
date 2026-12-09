<?php

declare(strict_types=1);

use AlfaSix\Alfakit\Tables\Columns\TextColumn;
use AlfaSix\Alfakit\Tables\Filters\QueryBuilder;
use AlfaSix\Alfakit\Tables\Filters\QueryBuilder\Constraints\TextConstraint;
use AlfaSix\Alfakit\Tables\Table;
use AlfaSix\Alfakit\Tables\TableState;
use AlfaSix\Alfakit\Tests\Fixtures\Models\Post;
use AlfaSix\Alfakit\Tests\Fixtures\Models\User;
use Illuminate\Http\Request;

/*
 * `%`, `_` and `\` typed into a search or a text filter are text, not LIKE wildcards: the
 * value is escaped with `!` and the SQL says `escape '!'` (the same on SQLite, MySQL,
 * MariaDB and PostgreSQL; `\` needs no escaping with another escape character).
 */

beforeEach(function (): void {
    $author = User::query()->create(['name' => 'Ada', 'email' => 'ada-like@example.com', 'password' => 'x']);

    foreach (['50% off', '500 items', 'a_b', 'axb', 'C:\\temp', 'Cx temp', 'Bang!'] as $index => $title) {
        $post = Post::query()->create(['title' => $title, 'slug' => 'like-'.$index, 'author_id' => $author->id]);

        if ($title === 'a_b') {
            $post->comments()->createMany(array_fill(0, 3, ['author_name' => 'A', 'body' => 'x']));
        }
    }
});

/**
 * @return list<string>
 */
function likeTitles(string $operator, string $value): array
{
    $rule = ['type' => 'constraint', 'constraint' => 'title', 'operator' => $operator, 'value' => $value];
    $state = TableState::fromRequest(Request::create('/', 'GET', ['filters' => ['queryBuilder' => ['query' => ['combinator' => 'and', 'rules' => [$rule]]]]]));
    $table = Table::make()->query(Post::query())->defaultSort('title')->columns([TextColumn::make('title')])
        ->filters([QueryBuilder::make()->constraints([TextConstraint::make('title')])])
        ->state($state);

    return array_map(static fn (array $record): string => $record['cells']['title']['state'], $table->toSchema()['records']);
}

it('matches % _ and backslash literally in query builder text rules', function (): void {
    expect(likeTitles('contains', '%'))->toBe(['50% off'])
        ->and(likeTitles('contains', '_'))->toBe(['a_b'])
        ->and(likeTitles('starts_with', '50%'))->toBe(['50% off'])
        ->and(likeTitles('ends_with', '_b'))->toBe(['a_b'])
        ->and(likeTitles('contains', ':\\'))->toBe(['C:\\temp'])
        ->and(likeTitles('contains', '!'))->toBe(['Bang!'])
        ->and(likeTitles('not_contains', '_'))->not->toContain('a_b')->toContain('axb')
        // Equality compares the value as it is.
        ->and(likeTitles('equals', 'a_b'))->toBe(['a_b']);
});

it('matches % and _ literally when searching an aggregate column', function (): void {
    $table = fn (array $query): array => array_column(Table::make()->query(Post::query())->columns([
        TextColumn::make('title'),
        TextColumn::make('comments_count')->counts('comments')->searchable(isIndividual: true),
    ])->state(TableState::fromRequest(Request::create('/', 'GET', $query)))->toSchema()['records'], 'key');

    expect($table(['columnSearch' => ['comments_count' => '_']]))->toBe([])
        ->and($table(['columnSearch' => ['comments_count' => '%']]))->toBe([])
        ->and($table(['columnSearch' => ['comments_count' => '3']]))->toHaveCount(1);
});

it('matches % and _ literally in table searches', function (): void {
    $titles = fn (array $query): array => array_map(
        static fn (array $record): string => $record['cells']['title']['state'],
        Table::make()->query(Post::query())->defaultSort('title')->columns([TextColumn::make('title')->searchable(isIndividual: true)])
            ->state(TableState::fromRequest(Request::create('/', 'GET', $query)))->toSchema()['records'],
    );

    expect($titles(['search' => '%']))->toBe(['50% off'])
        ->and($titles(['columnSearch' => ['title' => '_']]))->toBe(['a_b'])
        ->and($titles(['search' => 'C:\\']))->toBe(['C:\\temp']);
});
