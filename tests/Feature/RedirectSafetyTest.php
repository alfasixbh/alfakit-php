<?php

declare(strict_types=1);

use AlfaSix\Alfakit\Actions\Action;
use AlfaSix\Alfakit\Support\Url;
use AlfaSix\Alfakit\Tests\Fixtures\SchemaActions\SchemaActionsPage;
use Illuminate\Http\Request;

/*
 * Open redirects: `successRedirectUrl()`, `Page::redirect()` and the impersonation URLs follow
 * a path or a URL on the request's host; another host needs `external: true`; anything else
 * falls back to the default behaviour.
 */

dataset('redirect vectors', [
    // url, allowed by default, allowed with external: true
    'path' => ['/admin/posts?x=1#y', true, true],
    'root' => ['/', true, true],
    'path with a space' => ['/files/my doc', true, true],
    'same host' => ['https://app.test/admin', true, true],
    'same host, other case, port and scheme' => ['http://APP.test:8080/admin', true, true],
    'other host' => ['https://evil.test/', false, true],
    'checkout' => ['https://checkout.stripe.com/c/pay/x', false, true],
    'protocol-relative' => ['//evil.test', false, false],
    'slash backslash' => ['/\\evil.test', false, false],
    'tab inside' => ["/\t/evil.test", false, false],
    'backslash userinfo' => ['https://app.test\\@evil.test', false, false],
    'userinfo' => ['https://user@app.test/', false, false],
    'host as userinfo' => ['https://app.test@evil.test/', false, false],
    'scheme without slashes' => ['https:evil.test', false, false],
    'three slashes' => ['https:///evil.test', false, false],
    'javascript' => ['javascript:alert(1)', false, false],
    'mailto' => ['mailto:a@b.c', false, false],
    'ftp' => ['ftp://app.test/x', false, false],
    'relative without slash' => ['posts/1', false, false],
    'query only' => ['?page=2', false, false],
    'fragment only' => ['#top', false, false],
]);

it('allows only safe redirect targets', function (string $url, bool $default, bool $external): void {
    $request = Request::create('https://app.test/admin');

    expect(Url::safeRedirect($url, request: $request))->toBe($default ? $url : null)
        ->and(Url::safeRedirect($url, external: true, request: $request))->toBe($external ? $url : null);
})->with('redirect vectors');

it('has no redirect for empty values', function (): void {
    expect(Url::safeRedirect(null))->toBeNull()
        ->and(Url::safeRedirect(''))->toBeNull()
        ->and(Url::safeRedirect('   '))->toBeNull();
});

it('tells which allowed URLs leave the origin', function (): void {
    $request = Request::create('https://app.test/admin');

    expect(Url::leavesOrigin('/admin', $request))->toBeFalse()
        ->and(Url::leavesOrigin('https://app.test/x', $request))->toBeFalse()
        ->and(Url::leavesOrigin('https://app.test:443/x', $request))->toBeFalse()
        ->and(Url::leavesOrigin('http://app.test/x', $request))->toBeTrue()
        ->and(Url::leavesOrigin('https://app.test:8443/x', $request))->toBeTrue()
        ->and(Url::leavesOrigin('https://evil.test/x', $request))->toBeTrue();
});

it('drops an external successRedirectUrl unless the action opts in', function (): void {
    expect(Action::make('go')->successRedirectUrl('https://evil.test/phish')->getSuccessRedirectUrl())->toBeNull()
        ->and(Action::make('go')->successRedirectUrl('//evil.test')->getSuccessRedirectUrl())->toBeNull()
        ->and(Action::make('go')->successRedirectUrl('/admin/posts')->getSuccessRedirectUrl())->toBe('/admin/posts')
        ->and(Action::make('go')->successRedirectUrl('http://localhost/admin')->getSuccessRedirectUrl())->toBe('http://localhost/admin')
        ->and(Action::make('go')->successRedirectUrl('https://evil.test/ok', external: true)->getSuccessRedirectUrl())->toBe('https://evil.test/ok')
        ->and(Action::make('go')->successRedirectUrl('javascript:alert(1)', external: true)->getSuccessRedirectUrl())->toBeNull()
        ->and(Action::make('go')->successRedirectUrl(fn (): string => 'https://evil.test/x', external: fn (): bool => true)->getSuccessRedirectUrl())->toBe('https://evil.test/x');
});

function redirectingPage(Closure $configure): void
{
    SchemaActionsPage::reset();
    SchemaActionsPage::$headerActionsUsing = fn (): array => [$configure(Action::make('go')->action(fn () => null))];
}

it('goes back instead of following an external successRedirectUrl from request input', function (): void {
    $user = admin();
    $this->actingAs($user);
    redirectingPage(fn (Action $action): Action => $action->successRedirectUrl(fn (): mixed => request()->input('arguments.next')));

    inertiaPost($this, '/admin/_alfakit/actions', [
        'token' => SchemaActionsPage::token($user),
        'component' => 'page',
        'action' => 'go',
        'arguments' => ['next' => 'https://evil.test/phish'],
    ])->assertRedirect('http://localhost');

    inertiaPost($this, '/admin/_alfakit/actions', [
        'token' => SchemaActionsPage::token($user),
        'component' => 'page',
        'action' => 'go',
        'arguments' => ['next' => '/admin/posts'],
    ])->assertRedirect('http://localhost/admin/posts');

    SchemaActionsPage::reset();
});

it('follows an external successRedirectUrl it opted into with a full page load', function (): void {
    $user = admin();
    $this->actingAs($user);
    redirectingPage(fn (Action $action): Action => $action->successRedirectUrl('https://checkout.example.com/pay', external: true));

    inertiaPost($this, '/admin/_alfakit/actions', [
        'token' => SchemaActionsPage::token($user),
        'component' => 'page',
        'action' => 'go',
    ])->assertStatus(409)->assertHeader('X-Inertia-Location', 'https://checkout.example.com/pay');

    SchemaActionsPage::reset();
});

it('sends the page redirect helper back for a URL on another host', function (): void {
    $page = app(SchemaActionsPage::class);
    $redirect = (new ReflectionMethod($page, 'redirect'))->getClosure($page);

    $this->from('http://localhost/admin/forms-b');

    expect($redirect('https://evil.test/x')->getTargetUrl())->toBe('http://localhost/admin/forms-b')
        ->and($redirect('/admin/posts')->getTargetUrl())->toBe('http://localhost/admin/posts')
        ->and($redirect('https://docs.example.com/', external: true)->getTargetUrl())->toBe('https://docs.example.com/');
});

it('follows a redirect to another site that the handler returns itself with a full page load', function (): void {
    $user = admin();
    $this->actingAs($user);
    SchemaActionsPage::reset();
    SchemaActionsPage::$headerActionsUsing = fn (): array => [Action::make('go')->action(fn () => redirect()->away('https://docs.example.com/guide'))];

    inertiaPost($this, '/admin/_alfakit/actions', [
        'token' => SchemaActionsPage::token($user),
        'component' => 'page',
        'action' => 'go',
    ])->assertStatus(409)->assertHeader('X-Inertia-Location', 'https://docs.example.com/guide');

    SchemaActionsPage::reset();
});
