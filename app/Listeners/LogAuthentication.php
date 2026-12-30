<?php

namespace App\Listeners;

use App\Services\AuditLogger;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class LogAuthentication
{
    public function __construct(private AuditLogger $audit) {}

    /** @return array<class-string, string> */
    public function subscribe(): array
    {
        return [Login::class => 'onLogin', Logout::class => 'onLogout', Failed::class => 'onFailed', Lockout::class => 'onLockout'];
    }

    public function onLogin(Login $event): void
    {
        $this->audit->record('auth.login', $event->user, actorId: (int) $event->user->getAuthIdentifier());
    }

    public function onLogout(Logout $event): void
    {
        if ($event->user) {
            $this->audit->record('auth.logout', $event->user, actorId: (int) $event->user->getAuthIdentifier());
        }
    }

    public function onFailed(Failed $event): void
    {
        $this->failure('auth.failed', (string) ($event->credentials['email'] ?? ''));
    }

    public function onLockout(Lockout $event): void
    {
        $this->failure('auth.locked', $event->request->string('email')->toString());
    }

    private function failure(string $action, string $email): void
    {
        $changes = ['login_hash' => hash_hmac('sha256', Str::lower(trim($email)), (string) config('app.key'))];
        $this->audit->record($action, changes: $changes);
        Log::warning('authentication_event', ['action' => $action] + $changes);
    }
}
