<?php

namespace App\Exports;

use App\Models\NewsletterSubscriber;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;

class NewsletterSubscribersExport implements FromQuery, WithHeadings, WithMapping, ShouldAutoSize
{
    public function __construct(
        protected ?string $status = NewsletterSubscriber::STATUS_SUBSCRIBED,
        protected ?string $search = null,
    ) {
    }

    public function query(): Builder
    {
        return NewsletterSubscriber::query()
            ->with('user:id,name')
            ->when($this->status, fn (Builder $q) => $q->where('status', $this->status))
            ->when($this->search, fn (Builder $q) => $q->where('email', 'LIKE', '%' . $this->search . '%'))
            ->orderBy('id');
    }

    public function headings(): array
    {
        return [
            'Email',
            'Name',
            'Status',
            'Source',
            'Signed up',
            'Confirmed at',
            'Unsubscribe URL',
        ];
    }

    /**
     * @param  NewsletterSubscriber  $subscriber
     */
    public function map($subscriber): array
    {
        return [
            $subscriber->email,
            $subscriber->user?->name,
            $subscriber->status,
            $subscriber->source,
            $subscriber->created_at?->format('Y-m-d H:i'),
            $subscriber->confirmed_at?->format('Y-m-d H:i'),
            // Per-row signed link, usable as a merge field in an external mailing tool.
            $subscriber->unsubscribeUrl(),
        ];
    }
}
