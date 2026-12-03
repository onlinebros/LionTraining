<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keeps the training program closed to partners who chose to wait for their
 * commissions before paying. It opens as soon as their billing starts, either
 * when they reach the threshold or when they choose to start now from the
 * billing screen.
 */
class EnsureTrainingUnlocked
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null || ! $user->isOnCommissionHold()) {
            return $next($request);
        }

        $message = 'The training program is not open yet. When it opens, joining will be your choice.';

        if ($request->expectsJson()) {
            return response()->json([
                'message'  => $message,
                'redirect' => route('member.training-program'),
            ], 403);
        }

        return redirect()->route('member.training-program')->with('status', $message);
    }
}
