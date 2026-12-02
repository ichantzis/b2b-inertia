<?php

namespace App\Http\Controllers;

use App\Models\NewsletterSubscriber;
use App\Services\NewsletterService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Inertia\Inertia;
use Inertia\Response;

class NewsletterController extends Controller
{
    public const MSG_CONFIRMATION_SENT = 'Almost there! Check your inbox and click the link to confirm your subscription.';
    public const MSG_ALREADY_SUBSCRIBED = 'You are already subscribed to our newsletter.';
    public const MSG_MAIL_FAILED = 'We could not send the confirmation email right now. Please try again later.';

    public function __construct(protected NewsletterService $newsletter)
    {
    }

    /**
     * Footer sign-up form.
     */
    public function store(Request $request): RedirectResponse
    {
        // Honeypot: real visitors never see this field. Pretend success so bots learn nothing.
        if ($request->filled('website')) {
            return back()->with('success', self::MSG_CONFIRMATION_SENT);
        }

        $validated = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
        ]);

        $result = $this->newsletter->subscribe(
            $validated['email'],
            NewsletterSubscriber::SOURCE_FOOTER,
            $request->user(),
            $request->ip(),
        );

        return match ($result) {
            NewsletterService::RESULT_ALREADY_SUBSCRIBED => back()->with('success', self::MSG_ALREADY_SUBSCRIBED),
            NewsletterService::RESULT_MAIL_FAILED => back()->with('error', self::MSG_MAIL_FAILED),
            default => back()->with('success', self::MSG_CONFIRMATION_SENT),
        };
    }

    /**
     * Double opt-in link from the confirmation email.
     */
    public function confirm(Request $request, NewsletterSubscriber $subscriber): Response
    {
        // Checked here instead of the `signed` middleware so expired links get a friendly page.
        if (! $request->hasValidSignature()) {
            return $this->status('invalid');
        }

        if ($subscriber->isSubscribed()) {
            return $this->status('already_confirmed', $subscriber);
        }

        // Only a pending sign-up can be confirmed; an old link must not undo an unsubscribe.
        if (! $subscriber->isPending()) {
            return $this->status('invalid');
        }

        $this->newsletter->confirm($subscriber);

        return $this->status('confirmed', $subscriber);
    }

    /**
     * Unsubscribe link (from emails / exports). GET only shows a button, because mail
     * scanners prefetch links and would otherwise unsubscribe people.
     */
    public function unsubscribeForm(Request $request, NewsletterSubscriber $subscriber): Response
    {
        if (! $request->hasValidSignature()) {
            return $this->status('invalid');
        }

        if ($subscriber->isUnsubscribed()) {
            return $this->status('unsubscribed', $subscriber);
        }

        return $this->status('unsubscribe_prompt', $subscriber, [
            'unsubscribeAction' => URL::signedRoute('newsletter.unsubscribe.store', ['subscriber' => $subscriber->id]),
        ]);
    }

    public function unsubscribe(Request $request, NewsletterSubscriber $subscriber): RedirectResponse|Response
    {
        if (! $request->hasValidSignature()) {
            return $this->status('invalid');
        }

        $this->newsletter->unsubscribe($subscriber);

        return redirect()->to($subscriber->unsubscribeUrl());
    }

    protected function status(string $state, ?NewsletterSubscriber $subscriber = null, array $extra = []): Response
    {
        return Inertia::render('newsletter/Status', array_merge([
            'state' => $state,
            'email' => $subscriber?->email,
        ], $extra));
    }
}
