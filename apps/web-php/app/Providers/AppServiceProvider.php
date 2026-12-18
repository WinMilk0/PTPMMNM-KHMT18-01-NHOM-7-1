<?php

namespace App\Providers;

use App\Contracts\ModerationClientInterface;
use App\Models\Comment;
use App\Models\Stream;
use App\Policies\CommentPolicy;
use App\Policies\StreamPolicy;
use App\Services\HttpModerationClient;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(ModerationClientInterface::class, HttpModerationClient::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::before(fn ($user): ?bool => $user->hasRole('admin') ? true : null);
        Gate::policy(Stream::class, StreamPolicy::class);
        Gate::policy(Comment::class, CommentPolicy::class);
    }
}
