<?php

use Illuminate\Contracts\Cache\Store;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Siberfx\LaravelTryoto\app\Services\TryotoService;

function refreshCalls(): int
{
    return Http::recorded(fn (Request $request) => str_ends_with($request->url(), '/rest/v2/refreshToken'))->count();
}

it('exchanges the refresh token while holding the lock', function () {
    $lockHeld = null;

    Http::fake([
        '*/rest/v2/refreshToken' => function () use (&$lockHeld) {
            $lockHeld = !Cache::lock('oto_api_token_lock', 1)->get();

            return Http::response(['access_token' => 'access-token']);
        },
        '*' => Http::response(['success' => true]),
    ]);

    $this->oto()->accountInfo();

    expect($lockHeld)->toBeTrue()
        ->and(Cache::lock('oto_api_token_lock', 1)->get())->toBeTrue(); // released afterwards
});

it('reuses the token another worker fetched while it waited for the lock', function () {
    $this->fakeOto();
    $otherWorker = Cache::lock('oto_api_token_lock', 30);
    $otherWorker->get();

    // the other worker finishes its exchange while we are blocked on the lock
    Sleep::whenFakingSleep(function () use ($otherWorker) {
        Cache::put('oto_api_token', Crypt::encryptString('Bearer from-other-worker'), now()->addHour());
        $otherWorker->release();
    });

    expect($this->oto()->authorize())->toBe('Bearer from-other-worker')
        ->and(refreshCalls())->toBe(0);
});

it('fetches a token itself when the lock holder never finishes', function () {
    $this->fakeOto();
    Cache::lock('oto_api_token_lock', 300)->get();

    Sleep::whenFakingSleep(fn () => $this->travel(20)->seconds());

    expect($this->oto()->authorize())->toBe('Bearer access-token')
        ->and(refreshCalls())->toBe(1);
});

it('only exchanges once for many instances sharing the cache', function () {
    $this->fakeOto();

    foreach (range(1, 5) as $ignored) {
        app()->forgetInstance(TryotoService::class);
        $this->oto()->accountInfo();
    }

    expect(refreshCalls())->toBe(1);
});

it('keeps a token another worker renewed after a 401', function () {
    Cache::put('oto_api_token', Crypt::encryptString('Bearer old'), now()->addHour());

    Http::fake([
        '*/rest/v2/refreshToken' => Http::response(['access_token' => 'should-not-be-fetched']),
        '*/rest/v2/accountInfo' => function (Request $request) {
            if ($request->header('Authorization')[0] === 'Bearer old') {
                // meanwhile another worker already replaced the expired token
                Cache::put('oto_api_token', Crypt::encryptString('Bearer renewed-elsewhere'), now()->addHour());

                return Http::response(['message' => 'Unauthorized'], 401);
            }

            return Http::response(['companyName' => 'ACME']);
        },
    ]);

    expect($this->oto()->accountInfo())->toBe(['companyName' => 'ACME'])
        ->and(refreshCalls())->toBe(0)
        ->and(lastApiRequest()->header('Authorization'))->toBe(['Bearer renewed-elsewhere']);
});

it('fetches a new token after a 401 when the cache still holds the rejected one', function () {
    Cache::put('oto_api_token', Crypt::encryptString('Bearer old'), now()->addHour());
    Http::fake([
        '*/rest/v2/refreshToken' => Http::response(['access_token' => 'new']),
        '*/rest/v2/accountInfo' => fn (Request $request) => $request->header('Authorization')[0] === 'Bearer old'
            ? Http::response([], 401)
            : Http::response(['ok' => true]),
    ]);

    expect($this->oto()->accountInfo())->toBe(['ok' => true])
        ->and(refreshCalls())->toBe(1)
        ->and(Crypt::decryptString(Cache::get('oto_api_token')))->toBe('Bearer new');
});

it('works with cache stores that do not support locks', function () {
    // a minimal store without LockProvider
    $plain = new class implements Store
    {
        private array $items = [];

        public function get($key)
        {
            return $this->items[$key] ?? null;
        }

        public function many(array $keys)
        {
            return array_map(fn ($key) => $this->get($key), array_combine($keys, $keys));
        }

        public function put($key, $value, $seconds)
        {
            $this->items[$key] = $value;

            return true;
        }

        public function putMany(array $values, $seconds)
        {
            foreach ($values as $key => $value) {
                $this->put($key, $value, $seconds);
            }

return true;
        }

        public function increment($key, $value = 1)
        {
            return $this->items[$key] = ($this->items[$key] ?? 0) + $value;
        }

        public function decrement($key, $value = 1)
        {
            return $this->increment($key, -$value);
        }

        public function forever($key, $value)
        {
            return $this->put($key, $value, 0);
        }

        public function touch($key, $seconds)
        {
            return isset($this->items[$key]);
        }

        public function forget($key)
        {
            unset($this->items[$key]);

            return true;
        }

        public function flush()
        {
            $this->items = [];

            return true;
        }

        public function getPrefix()
        {
            return '';
        }
    };
    Cache::extend('plain', fn () => Cache::repository($plain));
    config(['cache.stores.plain' => ['driver' => 'plain'], 'cache.default' => 'plain']);
    $this->fakeOto();

    expect($this->oto()->authorize())->toBe('Bearer access-token');
});
