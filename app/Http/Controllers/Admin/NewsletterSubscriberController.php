<?php

namespace App\Http\Controllers\Admin;

use App\Exports\NewsletterSubscribersExport;
use App\Http\Controllers\Controller;
use App\Models\NewsletterSubscriber;
use App\Services\NewsletterService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class NewsletterSubscriberController extends Controller
{
    public function index(Request $request): Response
    {
        $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'status' => ['nullable', Rule::in(NewsletterSubscriber::STATUSES)],
        ]);

        $subscribers = NewsletterSubscriber::query()
            ->with('user:id,name')
            ->when($request->filled('search'), fn ($q) => $q->where('email', 'LIKE', '%' . $request->input('search') . '%'))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->input('status')))
            ->latest()
            ->paginate(20)
            ->withQueryString()
            ->through(fn (NewsletterSubscriber $s) => [
                'id' => $s->id,
                'email' => $s->email,
                'user_name' => $s->user?->name,
                'status' => $s->status,
                'source' => $s->source,
                'created_at' => $s->created_at?->toIso8601String(),
                'confirmed_at' => $s->confirmed_at?->toIso8601String(),
            ]);

        $counts = NewsletterSubscriber::query()
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        return Inertia::render('dashboard/newsletter/Index', [
            'subscribers' => $subscribers,
            'filters' => $request->only(['search', 'status']),
            'counts' => collect(NewsletterSubscriber::STATUSES)
                ->mapWithKeys(fn ($status) => [$status => (int) ($counts[$status] ?? 0)]),
        ]);
    }

    public function export(Request $request): BinaryFileResponse
    {
        $validated = $request->validate([
            'format' => ['nullable', Rule::in(['csv', 'xlsx'])],
            'search' => ['nullable', 'string', 'max:255'],
            // "all" exports every status; default is confirmed subscribers only.
            'status' => ['nullable', Rule::in([...NewsletterSubscriber::STATUSES, 'all'])],
        ]);

        $format = $validated['format'] ?? 'csv';
        $status = $validated['status'] ?? NewsletterSubscriber::STATUS_SUBSCRIBED;
        $status = $status === 'all' ? null : $status;

        $fileName = 'newsletter-subscribers-' . now()->format('Y-m-d') . '.' . $format;

        return Excel::download(new NewsletterSubscribersExport($status, $validated['search'] ?? null), $fileName);
    }

    public function unsubscribe(NewsletterSubscriber $subscriber, NewsletterService $newsletter): RedirectResponse
    {
        $newsletter->unsubscribe($subscriber);

        return back()->with('success', "{$subscriber->email} has been unsubscribed.");
    }

    public function destroy(NewsletterSubscriber $subscriber): RedirectResponse
    {
        $email = $subscriber->email;
        $subscriber->delete();

        return back()->with('success', "{$email} has been deleted.");
    }
}
