<?php

namespace Iquesters\SocialEngagement\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Iquesters\Foundation\System\Traits\Loggable;
use Iquesters\SocialEngagement\Support\Webhook;

/** Where Meta sends its messages (/social-engagement/webhook). No sign-in or CSRF: each one is signed with the Meta app's secret. */
class WebhookController extends Controller
{
    use Loggable;

    /** Meta checks the address when it is entered. PHP turns the dots of hub.mode into underscores. */
    public function verify(Request $request): Response
    {
        $text = fn (string $key) => is_string($request->query($key)) ? $request->query($key) : '';
        $token = Webhook::verifyToken();
        abort_unless($token !== null && $text('hub_mode') === 'subscribe' && hash_equals($token, $text('hub_verify_token')) && ctype_alnum($text('hub_challenge')), 403);

        return response($text('hub_challenge'), 200, ['Content-Type' => 'text/plain']);
    }

    /** An error here answers 500, so Meta sends the message again. */
    public function receive(Request $request): Response
    {
        if (! Webhook::signed((string) $request->getContent(), (string) $request->header('X-Hub-Signature-256'))) {
            static::logWarning('A message with a wrong signature was refused: not from Meta, or the app secret in the settings is not the Meta app\'s');
            abort(403);
        }
        Webhook::receive((string) $request->getContent());

        return response('OK', 200, ['Content-Type' => 'text/plain']);
    }
}
