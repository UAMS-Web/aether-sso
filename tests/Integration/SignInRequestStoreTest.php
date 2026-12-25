<?php

declare(strict_types=1);

use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\Repository;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use UAMSWeb\Aether\Sso\SignIn\SignInRequestStore;

/**
 * Sign-in requests kept on the server: one per sign-in, readable once, and
 * only for their lifetime.
 *
 * @command  vendor/bin/pest tests/Integration/SignInRequestStoreTest.php
 */

/**
 * A store on this worker's in-memory cache.
 *
 * @return SignInRequestStore The store under test.
 */
function ssoSignInRequestStore(): SignInRequestStore
{
    return new SignInRequestStore(Cache::store('array'));
}

it('creates a request with an unguessable identifier, the return path and the time', function (): void {
    // Freeze time and start a request
    $this->freezeTime();
    $request = ssoSignInRequestStore()->create('/cp/collections');

    // Expect an identifier a SAML request may carry, and the path and time kept
    expect($request->id)->toMatch('/^_[0-9a-f]{40}$/')
        ->and($request->returnPath)->toBe('/cp/collections')
        ->and($request->createdAt)->toBe(now()->getTimestamp());
});

it('creates a new identifier for each sign-in', function (): void {
    $store = ssoSignInRequestStore();

    // Expect two requests to differ
    expect($store->create('/')->id)->not->toBe($store->create('/')->id);
});

it('returns the stored request on the first read and deletes it', function (): void {
    // Start a request and read it back
    $store = ssoSignInRequestStore();
    $created = $store->create('/cp');
    $read = $store->pull($created->id);

    // Expect the same request, and nothing left in the cache
    expect($read)->toEqual($created)
        ->and(Cache::store('array')->has(SignInRequestStore::KEY_PREFIX.$created->id))->toBeFalse();
});

it('returns nothing on a second read of the same request', function (): void {
    // Start a request and read it once
    $store = ssoSignInRequestStore();
    $id = $store->create('/cp')->id;
    $store->pull($id);

    // Expect the second read to find nothing
    expect($store->pull($id))->toBeNull();
});

it('returns nothing for a request it never made', function (): void {
    // Expect an unknown identifier to find nothing
    expect(ssoSignInRequestStore()->pull('_'.str_repeat('0', 40)))->toBeNull();
});

it('keeps a request readable until its time limit', function (): void {
    // Start a request at a whole second and move to 599 seconds, the last second of its 600-second lifetime
    $this->travelTo(Carbon::createFromTimestamp(1_800_000_000));
    $store = ssoSignInRequestStore();
    $id = $store->create('/cp')->id;
    $this->travel(599)->seconds();

    // Expect it still to be read
    expect($store->pull($id)?->returnPath)->toBe('/cp');
});

it('returns nothing once the time limit is reached', function (): void {
    // Start a request at a whole second and move to 600 seconds, the end of its lifetime
    $this->travelTo(Carbon::createFromTimestamp(1_800_000_000));
    $store = ssoSignInRequestStore();
    $id = $store->create('/cp')->id;
    $this->travel(600)->seconds();

    // Expect the read to find nothing
    expect($store->pull($id))->toBeNull();
});

it('returns nothing for an entry it did not write, and deletes it', function (mixed $stored): void {
    // Plant an entry under a request key
    Cache::store('array')->put(SignInRequestStore::KEY_PREFIX.'_planted', $stored, 60);

    // Expect the read to refuse it and remove it
    expect(ssoSignInRequestStore()->pull('_planted'))->toBeNull()
        ->and(Cache::store('array')->has(SignInRequestStore::KEY_PREFIX.'_planted'))->toBeFalse();
})->with([
    'a string' => 'not a request',
    'no return path' => [['created_at' => 1]],
    'no time' => [['return_path' => '/']],
    'a time that is not a number' => [['return_path' => '/', 'created_at' => '1']],
]);

it('returns nothing when another read deleted the request first', function (): void {
    // A store whose delete removes the entry but reports that something else already had
    $cache = new Repository(new class extends ArrayStore
    {
        /**
         * Delete the entry, reporting that it was already gone.
         *
         * @param  string  $key  The cache key.
         * @return bool Always false.
         */
        #[Override]
        public function forget($key)
        {
            parent::forget($key);

            return false;
        }
    });
    $store = new SignInRequestStore($cache);
    $id = $store->create('/cp')->id;

    // Expect this read to lose the race
    expect($store->pull($id))->toBeNull();
});

it('resolves from the container on the default cache', function (): void {
    // Start a request through a resolved store and read it through another
    $id = app(SignInRequestStore::class)->create('/cp')->id;

    // Expect the second instance to read what the first kept
    expect(app(SignInRequestStore::class)->pull($id)?->returnPath)->toBe('/cp');
});
