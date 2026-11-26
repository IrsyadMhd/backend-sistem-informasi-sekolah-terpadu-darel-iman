<?php

namespace App\Support;

use Closure;
use DateTimeInterface;
use Illuminate\Cache\RateLimiter;
use Illuminate\Support\Carbon;

/**
 * RateLimiter berbasis waktu nyata (wall-clock) agar middleware throttle dan
 * TTL DatabaseStore/cache tidak terdistorsi oleh Accelerated Simulation Clock.
 */
class RealTimeRateLimiter extends RateLimiter
{
    private function withRealTime(callable $callback): mixed
    {
        $previous = Carbon::hasTestNow() ? Carbon::getTestNow() : null;
        if ($previous !== null) {
            Carbon::setTestNow();
        }

        try {
            return $callback();
        } finally {
            if ($previous !== null) {
                Carbon::setTestNow($previous);
            }
        }
    }

    public function attempt($key, $maxAttempts, Closure $callback, $decaySeconds = 60)
    {
        if ($this->tooManyAttempts($key, $maxAttempts)) {
            return false;
        }

        if (is_null($result = $callback())) {
            $result = true;
        }

        return tap($result, function () use ($key, $decaySeconds) {
            $this->hit($key, $decaySeconds);
        });
    }

    public function tooManyAttempts($key, $maxAttempts)
    {
        return $this->withRealTime(fn () => parent::tooManyAttempts($key, $maxAttempts));
    }

    public function increment($key, $decaySeconds = 60, $amount = 1)
    {
        return $this->withRealTime(fn () => parent::increment($key, $decaySeconds, $amount));
    }

    public function attempts($key)
    {
        return $this->withRealTime(fn () => parent::attempts($key));
    }

    public function resetAttempts($key)
    {
        return $this->withRealTime(fn () => parent::resetAttempts($key));
    }

    public function remaining($key, $maxAttempts)
    {
        return $this->withRealTime(fn () => parent::remaining($key, $maxAttempts));
    }

    public function clear($key)
    {
        $this->withRealTime(fn () => parent::clear($key));
    }

    public function availableIn($key)
    {
        return $this->withRealTime(fn () => parent::availableIn($key));
    }

    protected function currentTime(): int
    {
        return time();
    }

    protected function availableAt($delay = 0): int
    {
        $delay = $this->parseDateInterval($delay);

        return $delay instanceof DateTimeInterface
            ? $delay->getTimestamp()
            : time() + (int) $delay;
    }
}
