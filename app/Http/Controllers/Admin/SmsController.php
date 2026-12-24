<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SmsCampaign;
use App\Models\SmsMessage;
use App\Models\SmsOptOut;
use App\Models\SmsTemplate;
use App\Services\Audit\AuditLogger;
use App\Services\Settings\StoreSettings;
use App\Services\Sms\SmsCampaignService;
use App\Services\Sms\SmsPhone;
use App\Services\Sms\SmsService;
use App\Support\TablePagination;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class SmsController extends Controller
{
    public function index(Request $request, StoreSettings $settings, SmsCampaignService $campaigns): Response
    {
        $customersCount = count($campaigns->customerRecipients());

        $segments = collect(SmsCampaign::SEGMENTS)
            ->map(fn (string $label, string $value): array => [
                'value' => $value,
                'label' => $label,
                'recipients_count' => count($campaigns->customerRecipients($value)),
            ])
            ->values()
            ->all();

        $templates = SmsTemplate::query()
            ->orderBy('name')
            ->get()
            ->map(fn (SmsTemplate $template): array => [
                'id' => $template->id,
                'name' => $template->name,
                'body' => $template->body,
                'destroy_url' => route('admin.sms.templates.destroy', ['template' => $template]),
            ])
            ->values()
            ->all();

        $optOuts = SmsOptOut::query()
            ->with('creator:id,name')
            ->orderByDesc('id')
            ->limit(100)
            ->get()
            ->map(fn (SmsOptOut $optOut): array => [
                'id' => $optOut->id,
                'phone' => $optOut->phone,
                'reason' => $optOut->reason,
                'created_by' => $optOut->creator?->name ?? 'Admin',
                'created_at_label' => $optOut->created_at?->timezone(config('app.timezone'))->format('j M Y, g:ia'),
                'destroy_url' => route('admin.sms.opt-outs.destroy', ['optOut' => $optOut]),
            ])
            ->values()
            ->all();

        $campaigns = SmsCampaign::query()
            ->withCount([
                'messages as queued_count' => fn ($query) => $query->where('status', SmsMessage::STATUS_QUEUED),
            ])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(TablePagination::resolve($request, 10))
            ->withQueryString()
            ->through(fn (SmsCampaign $campaign): array => $this->campaignPayload($campaign));

        $recent = SmsMessage::query()
            ->orderByDesc('id')
            ->limit(8)
            ->get()
            ->map(fn (SmsMessage $message): array => [
                'id' => $message->id,
                'phone' => $message->phone,
                'message' => $message->message,
                'kind' => $message->kind,
                'kind_label' => SmsMessage::kindLabelFor($message->kind),
                'status' => $message->status,
                'status_label' => SmsMessage::statusLabelFor($message->status),
                'error' => $message->error,
                'created_at_label' => $message->created_at
                    ?->timezone(config('app.timezone'))
                    ->format('j M Y, g:ia'),
            ])
            ->values()
            ->all();

        return Inertia::render('admin/sms/index', [
            'sms' => $this->smsPayload($settings),
            'audience' => [
                'customers_count' => $customersCount,
                'segments' => $segments,
            ],
            'templates' => $templates,
            'optOuts' => $optOuts,
            'campaigns' => $campaigns,
            'recent' => $recent,
            'limits' => [
                'max_length' => (int) config('sms.max_length', 640),
                'unit_cost_kes' => (float) config('sms.unit_cost_kes', 0.8),
            ],
        ]);
    }

    public function store(Request $request, SmsCampaignService $campaigns): RedirectResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'message' => ['required', 'string', 'min:3', 'max:'.(int) config('sms.max_length', 640)],
            'audience' => ['required', Rule::in([SmsCampaign::AUDIENCE_CUSTOMERS, SmsCampaign::AUDIENCE_MANUAL])],
            'manual_recipients' => ['nullable', 'string', 'max:20000'],
            'segment' => ['nullable', Rule::in(array_keys(SmsCampaign::SEGMENTS))],
            'scheduled_at' => ['nullable', 'date'],
            'template_id' => ['nullable', 'integer', Rule::exists('sms_templates', 'id')],
        ], [
            'message.max' => 'Keep the offer message under '.(int) config('sms.max_length', 640).' characters.',
            'manual_recipients.required' => 'Paste at least one phone number.',
        ]);

        $campaign = $campaigns->create(
            $request->user(),
            trim($validated['title']),
            trim($validated['message']),
            $validated['audience'],
            $validated['manual_recipients'] ?? null,
            $validated['segment'] ?? 'all',
            $validated['scheduled_at'] ?? null,
            isset($validated['template_id']) ? (int) $validated['template_id'] : null,
        );

        $scheduled = $campaign->status === SmsCampaign::STATUS_SCHEDULED;

        return redirect()
            ->route('admin.sms.show', ['campaign' => $campaign])
            ->with('success', $scheduled
                ? "SMS campaign “{$campaign->title}” scheduled for {$campaign->scheduled_at?->timezone(config('app.timezone'))->format('j M Y, g:ia')} ({$campaign->total_recipients} recipient".($campaign->total_recipients === 1 ? '' : 's').').'
                : "SMS campaign “{$campaign->title}” queued for {$campaign->total_recipients} recipient".($campaign->total_recipients === 1 ? '' : 's').'.');
    }

    public function show(Request $request, SmsCampaign $campaign, StoreSettings $settings): Response
    {
        $campaign->loadCount([
            'messages as queued_count' => fn ($query) => $query->where('status', SmsMessage::STATUS_QUEUED),
        ]);

        $messages = $campaign->messages()
            ->orderBy('id')
            ->paginate(TablePagination::resolve($request, 50))
            ->withQueryString()
            ->through(fn (SmsMessage $message): array => [
                'id' => $message->id,
                'phone' => $message->phone,
                'status' => $message->status,
                'status_label' => SmsMessage::statusLabelFor($message->status),
                'provider_message_id' => $message->provider_message_id,
                'provider_status' => $message->provider_status,
                'error' => $message->error,
                'sent_at_label' => $message->sent_at
                    ?->timezone(config('app.timezone'))
                    ->format('j M Y, g:ia'),
            ]);

        return Inertia::render('admin/sms/show', [
            'campaign' => [
                ...$this->campaignPayload($campaign),
                'message' => $campaign->message,
                'completed_at_label' => $campaign->completed_at
                    ?->timezone(config('app.timezone'))
                    ->format('j M Y, g:ia'),
            ],
            'messages' => $messages,
            'sms' => $this->smsPayload($settings),
            'index_url' => route('admin.sms.index'),
            'retry_url' => route('admin.sms.retry', ['campaign' => $campaign]),
        ]);
    }

    public function retry(SmsCampaign $campaign, SmsService $sms, SmsCampaignService $campaigns): RedirectResponse
    {
        if (! $sms->isConfigured()) {
            return back()->with('error', "SMS is not configured yet. Add your Africa's Talking API key in Admin Settings → SMS.");
        }

        $retried = $campaigns->retryFailed($campaign);

        if ($retried === 0) {
            return back()->with('info', 'There are no failed SMS messages to retry.');
        }

        return back()->with('success', "Retrying {$retried} failed SMS message".($retried === 1 ? '' : 's').'.');
    }

    public function sendTest(Request $request, SmsService $sms): RedirectResponse
    {
        $validated = $request->validate([
            'phone' => ['required', 'string', 'max:30'],
            'message' => ['required', 'string', 'min:2', 'max:320'],
        ]);

        $phone = SmsPhone::normalize($validated['phone']);

        if ($phone === null) {
            throw ValidationException::withMessages([
                'phone' => 'Enter a valid mobile number, e.g. 0712 345 678 or the simulated number from the Africa\'s Talking simulator.',
            ]);
        }

        if (! $sms->isConfigured()) {
            throw ValidationException::withMessages([
                'phone' => "SMS is not configured yet. Add your Africa's Talking API key in Admin Settings → SMS.",
            ]);
        }

        $result = $sms->send(
            phone: $phone,
            message: trim($validated['message']),
            kind: SmsMessage::KIND_TEST,
            userId: $request->user()?->id,
        );

        if (! $result->success) {
            return back()->with('error', 'Test SMS failed: '.($result->error ?? 'Unknown SMS provider error.'));
        }

        $reference = $result->messageId ? " (message ID {$result->messageId})" : '';

        return back()->with('success', "Test SMS sent to {$phone}{$reference}.");
    }

    public function storeTemplate(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('sms_templates', 'name')],
            'body' => ['required', 'string', 'min:3', 'max:'.(int) config('sms.max_length', 640)],
        ], [
            'name.unique' => 'A template with that name already exists — pick another name or delete the old one.',
        ]);

        $template = SmsTemplate::query()->create([
            'name' => trim($validated['name']),
            'body' => trim($validated['body']),
        ]);

        return back()->with('success', "SMS template “{$template->name}” saved.");
    }

    public function destroyTemplate(SmsTemplate $template): RedirectResponse
    {
        $name = $template->name;
        $template->delete();

        return back()->with('success', "SMS template “{$name}” deleted.");
    }

    public function storeOptOut(Request $request, AuditLogger $audit): RedirectResponse
    {
        $validated = $request->validate([
            'phone' => ['required', 'string', 'max:30'],
            'reason' => ['nullable', 'string', 'max:160'],
        ]);

        $phone = SmsPhone::normalize($validated['phone']);

        if ($phone === null) {
            throw ValidationException::withMessages([
                'phone' => 'Enter a valid phone number to opt out, e.g. 0712 345 678.',
            ]);
        }

        $optOut = SmsOptOut::query()->updateOrCreate(
            ['phone' => $phone],
            [
                'reason' => isset($validated['reason']) && trim($validated['reason']) !== '' ? trim($validated['reason']) : null,
                'created_by_id' => $request->user()?->id,
            ],
        );

        $audit->record($request, 'sms.opt_out_added', "Added SMS opt-out for {$phone}", $optOut, [
            'phone' => $phone,
        ]);

        return back()->with('success', "{$phone} will be skipped by all future customer and manual SMS sends.");
    }

    public function destroyOptOut(Request $request, SmsOptOut $optOut, AuditLogger $audit): RedirectResponse
    {
        $phone = $optOut->phone;
        $optOut->delete();

        $audit->record($request, 'sms.opt_out_removed', "Removed SMS opt-out for {$phone}", null, [
            'phone' => $phone,
        ]);

        return back()->with('success', "SMS opt-out removed for {$phone}.");
    }

    /**
     * @return array<string, mixed>
     */
    private function campaignPayload(SmsCampaign $campaign): array
    {
        return [
            'id' => $campaign->id,
            'title' => $campaign->title,
            'audience' => $campaign->audience,
            'audience_label' => SmsCampaign::audienceLabelFor($campaign->audience),
            'segment_label' => $campaign->audience === SmsCampaign::AUDIENCE_CUSTOMERS ? SmsCampaign::segmentLabelFor($campaign->segment) : null,
            'scheduled_at_label' => $campaign->scheduled_at?->timezone(config('app.timezone'))->format('j M Y, g:ia'),
            'status' => $campaign->status,
            'status_label' => SmsCampaign::statusLabelFor($campaign->status),
            'total_recipients' => $campaign->total_recipients,
            'sent_count' => $campaign->sent_count,
            'failed_count' => $campaign->failed_count,
            'queued_count' => (int) ($campaign->queued_count ?? max(0, $campaign->total_recipients - $campaign->sent_count - $campaign->failed_count)),
            'message_excerpt' => Str::limit($campaign->message, 90),
            'created_at_label' => $campaign->created_at
                ?->timezone(config('app.timezone'))
                ->format('j M Y, g:ia'),
            'url' => route('admin.sms.show', ['campaign' => $campaign]),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function smsPayload(StoreSettings $settings): array
    {
        $status = $settings->smsStatus();

        return [
            ...$status,
            'providers' => collect((array) config('sms.providers', []))
                ->map(fn (string $label, string $value): array => [
                    'value' => $value,
                    'label' => $label,
                ])
                ->values()
                ->all(),
            'simulator_url' => config('sms.africastalking.simulator_url'),
        ];
    }
}
