<?php

namespace App\Http\Controllers\Timer;

use App\Http\Controllers\Controller;
use App\Http\Requests\Timer\TimerTaskRequest;
use App\Models\User;
use App\Timer\Timer;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;

class TimerController extends Controller
{
    public function __construct(private readonly Timer $timer) {}

    public function start(TimerTaskRequest $request, #[CurrentUser] User $user): RedirectResponse
    {
        $this->timer->start($user, $request->task());

        return back();
    }

    public function switchTask(TimerTaskRequest $request, #[CurrentUser] User $user): RedirectResponse
    {
        $this->timer->switchTask($user, $request->task());

        return back();
    }

    public function stop(#[CurrentUser] User $user): RedirectResponse
    {
        $this->timer->stop($user);

        return back();
    }

    public function takeBreak(#[CurrentUser] User $user): RedirectResponse
    {
        $this->timer->takeBreak($user);

        return back();
    }

    public function endBreak(#[CurrentUser] User $user): RedirectResponse
    {
        $this->timer->endBreak($user);

        return back();
    }
}
