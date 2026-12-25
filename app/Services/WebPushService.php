<?php

namespace App\Services;

use App\Events\UserNotified;
use App\Jobs\SendWebPushNotification;
use App\Models\PushSubscription;
use App\Models\User;
use App\Models\UserNotification;
use App\Support\Localized;
use Closure;
use GuzzleHttp\Client;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Log;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;
use Throwable;

class WebPushService
{
    public function isConfigured(): bool
    {
        return filled(config('cmms.vapid.public_key')) && filled(config('cmms.vapid.private_key'));
    }

    public function publicKey(): ?string
    {
        return config('cmms.vapid.public_key');
    }

    /**
     * @param  iterable<int>|int  $userIds
     * @param  Closure(string $locale): array{0: string, 1: string}  $message  title and body
     */
    public function sendLocalized(iterable|int $userIds, Closure $message, ?string $url = null, ?string $tag = null): void
    {
        $this->sendTo(User::query()->whereKey(collect($userIds))->where('is_active', true)->get(['id', 'locale']), $message, $url, $tag);
    }

    /**
     * Writes the message once per language, stores it for the bell and pushes it to open tabs and subscribed browsers.
     *
     * @param  Collection<int, User>  $users
     * @param  Closure(string $locale): array{0: string, 1: string}  $message  title and body
     */
    public function sendTo(Collection $users, Closure $message, ?string $url = null, ?string $tag = null): void
    {
        if ($users->isEmpty()) {
            return;
        }

        $owners = $this->isConfigured()
            ? PushSubscription::query()->whereIn('user_id', $users->modelKeys())->pluck('user_id', 'id')
            : collect();

        foreach ($users->groupBy(fn (User $user) => $user->preferredLocale()) as $locale => $group) {
            [$title, $body] = Localized::in($locale, $message);
            $text = ['title' => $title, 'body' => $body, 'url' => $url, 'tag' => $tag];

            UserNotification::query()->fillAndInsert($group->map(fn (User $user) => ['user_id' => $user->id, ...$text])->values()->all());
            UserNotified::dispatch($group->modelKeys(), ...$text);

            $subscriptions = $owners->intersect($group->modelKeys())->keys()->all();
            if ($subscriptions !== []) {
                $job = new SendWebPushNotification($subscriptions, json_encode($text, JSON_UNESCAPED_UNICODE));
                config('queue.default') === 'sync' ? dispatch($job)->afterResponse() : dispatch($job);
            }
        }
    }

    /** @param  Collection<int, PushSubscription>  $subscriptions */
    public function deliver(Collection $subscriptions, string $payload): void
    {
        try {
            $webPush = new WebPush(['VAPID' => [
                'subject' => config('cmms.vapid.subject'),
                'publicKey' => config('cmms.vapid.public_key'),
                'privateKey' => config('cmms.vapid.private_key'),
            ]], ['TTL' => 86400, 'urgency' => 'high'], new Client(['timeout' => 10, 'connect_timeout' => 5]));

            foreach ($subscriptions as $subscription) {
                $webPush->queueNotification(Subscription::create([
                    'endpoint' => $subscription->endpoint,
                    'publicKey' => $subscription->p256dh,
                    'authToken' => $subscription->auth,
                    'contentEncoding' => 'aes128gcm',
                ]), $payload);
            }

            foreach ($webPush->flush() as $report) {
                if ($report->isSubscriptionExpired()) {
                    PushSubscription::query()->where('endpoint_hash', hash('sha256', $report->getEndpoint()))->delete();
                } elseif (! $report->isSuccess()) {
                    Log::warning('Web push failed', ['reason' => $report->getReason()]);
                }
            }
        } catch (Throwable $e) {
            Log::warning('Web push error', ['error' => $e->getMessage()]);
        }
    }
}
