<?php

namespace App\Http\Controllers;

use App\Models\Order;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\View as Views;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DesignReviewController extends Controller
{
    public function store(Request $request, Order $order): RedirectResponse
    {
        abort_unless($order->type === 'undangan_produksi', 404);
        $data = $request->validate([
            'version' => ['required', 'integer'],
            'design' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:30720'],
            'deadline' => [$order->acc_workflow === null ? 'required' : 'nullable', 'date_format:Y-m-d', 'after_or_equal:today'],
            'shipping_date' => ['nullable', 'date_format:Y-m-d'],
            'production_days' => ['nullable', 'integer', 'min:1', 'max:365'],
            'recipient' => ['nullable', 'string', 'max:150'],
            'shipping_phone' => ['nullable', 'string', 'max:40'],
            'address' => ['nullable', 'string', 'max:1000'],
            'finishing_notes' => ['nullable', 'string', 'max:1000'],
        ], [
            'design.required' => 'Pilih file desain terlebih dahulu.',
            'design.uploaded' => 'File desain gagal terunggah. Pilih ulang filenya (maksimal 30 MB), lalu coba lagi.',
            'design.mimes' => 'File desain harus berformat JPG, PNG, WebP, atau PDF.',
            'design.max' => 'File desain melebihi 30 MB. Perkecil filenya, lalu unggah lagi.',
        ]);

        $file = $request->file('design');
        $path = $file->store('designs', 'local');
        if ($path === false) {
            throw ValidationException::withMessages(['design' => 'File desain gagal disimpan. Coba lagi.']);
        }

        try {
            $obsoleteFiles = DB::transaction(function () use ($order, $data, $path, $file): array {
                $current = Order::lockForUpdate()->findOrFail($order->id);
                if ($current->version !== (int) $data['version'] || $current->current_stage !== 'ACC') {
                    throw ValidationException::withMessages(['design' => 'Muat ulang halaman dan pastikan order berada di tahap ACC.']);
                }
                if ($current->approved_design_path && $current->grand_total > 0 && $current->balance <= 0) {
                    throw ValidationException::withMessages(['design' => 'Desain yang sudah disetujui dan dilunasi terkunci.']);
                }

                $workflow = $current->acc_workflow;
                $previous = $current->design_review['path'] ?? null;
                // JPG copies that were briefly made next to PDF designs on 21-12-2026.
                $oldCopies = $current->design_review['previews'] ?? [];
                $review = [
                    'token' => (string) Str::uuid(),
                    'path' => $path,
                    'mime' => $file->getMimeType(),
                    'status' => 'pending',
                    'deadline' => isset($workflow['deadline_at']) ? Carbon::parse($workflow['deadline_at'])->toDateString() : $data['deadline'],
                    'shipping_date' => $data['shipping_date'] ?? null,
                    'production_days' => $data['production_days'] ?? null,
                    'recipient' => $data['recipient'] ?? $current->customer_name,
                    'shipping_phone' => $data['shipping_phone'] ?? $current->phone,
                    'address' => $data['address'] ?? null,
                    'finishing_notes' => $data['finishing_notes'] ?? null,
                    'product' => $current->product_name,
                    'quantity' => $current->quantity,
                    'event_date' => $current->event_date?->toDateString(),
                ];
                if ($workflow !== null) {
                    if (! isset($workflow['cycle'], $workflow['deadline_at']) || now()->gte(Carbon::parse($workflow['deadline_at']))) {
                        throw ValidationException::withMessages(['design' => 'Atur durasi ACC sebelum mengunggah desain.']);
                    }
                    $review['cycle'] = $workflow['cycle'];
                    // A new file keeps the link and PIN the customer already has.
                    if (isset($current->design_review['cycle'], $workflow['pin'])) {
                        $review['token'] = $current->design_review['token'];
                    } else {
                        $workflow['pin'] = Crypt::encryptString((string) random_int(100000, 999999));
                    }
                }
                $current->update(['design_review' => $review, 'acc_workflow' => $workflow, 'version' => $current->version + 1]);

                return array_filter([$previous === $current->approved_design_path ? null : $previous, ...$oldCopies]);
            }, 3);
        } catch (\Throwable $exception) {
            Storage::disk('local')->delete($path);

            throw $exception;
        }
        Storage::disk('local')->delete($obsoleteFiles);

        return back()->with('success', 'File diunggah. Tautan ACC siap dibagikan.');
    }

    public function show(Request $request, Order $order, string $revision): View|JsonResponse
    {
        $review = $this->review($order, $revision);
        $link = $order->designReviewUrl();
        if (isset($review['cycle']) && ! $this->isUnlocked($request, $order)) {
            $unlockLink = $order->designReviewUrl('design.unlock');
            if ($request->expectsJson()) {
                return response()->json(['pin_required' => true, 'unlock_url' => $unlockLink]);
            }
            abort_unless(Views::exists('orders.design-access'), 403, 'Masukkan PIN melalui halaman akses ACC.');

            return view('orders.design-access', compact('link', 'unlockLink'));
        }

        $fileLink = $order->designReviewUrl('design.preview');
        $designVersion = $this->designVersion($review);
        $signatureRequired = isset($review['cycle']);
        $deadlineAt = $order->acc_workflow['deadline_at'] ?? null;

        $signatureLink = $signatureRequired && $order->hasCurrentDesignApproval()
            ? $order->designReviewUrl('design.signature')
            : null;

        return view('orders.design-review', compact('order', 'review', 'link', 'fileLink', 'designVersion', 'signatureRequired', 'deadlineAt', 'signatureLink'));
    }

    public function unlock(Request $request, Order $order, string $revision): RedirectResponse
    {
        $review = $this->review($order, $revision);
        abort_unless(isset($review['cycle'], $order->acc_workflow['pin']), 404);
        $pin = $request->input('pin');
        if (! is_string($pin) || ! hash_equals(Crypt::decryptString($order->acc_workflow['pin']), $pin)) {
            return redirect()->to($order->designReviewUrl())->withErrors(['pin' => 'PIN persetujuan desain tidak sesuai.']);
        }

        $request->session()->regenerate();
        $request->session()->put('acc_access.'.$revision, $order->acc_workflow['deadline_at']);

        return redirect()->to($order->designReviewUrl());
    }

    public function share(Order $order): JsonResponse
    {
        $review = $order->design_review;
        abort_unless(isset($review['cycle'], $order->acc_workflow['pin'])
            && $review['cycle'] === $order->acc_workflow['cycle'] && $review['status'] === 'pending' && $order->current_stage === 'ACC', 404);

        $link = $order->designReviewUrl();
        $pin = Crypt::decryptString($order->acc_workflow['pin']);

        return response()->json([
            'link' => $link,
            'pin' => $pin,
            'message' => "Mohon periksa dan setujui desain order {$order->number} melalui tautan berikut.
{$link}
PIN: {$pin}",
        ]);
    }

    public function renew(Request $request, Order $order): RedirectResponse|JsonResponse
    {
        $data = $request->validate([
            'version' => ['required', 'integer'],
            'acc_duration_hours' => ['required', 'integer', 'between:1,8760'],
        ]);

        $activating = $order->acc_workflow === null;
        $current = DB::transaction(function () use ($order, $data): Order {
            $current = Order::lockForUpdate()->findOrFail($order->id);
            $workflow = $current->acc_workflow;
            if ($current->version !== (int) $data['version']) {
                throw ValidationException::withMessages(['version' => 'Order telah diubah. Muat ulang halaman.']);
            }
            $review = $current->design_review;
            $activating = $workflow === null && in_array($review['status'] ?? null, [null, 'pending'], true);
            if ($current->type !== 'undangan_produksi' || $current->current_stage !== 'ACC'
                || (! $activating && ! ($current->acc_timing['expired'] ?? false))) {
                throw ValidationException::withMessages(['acc_duration_hours' => 'Durasi dapat diatur untuk ACC lama yang belum disetujui atau ACC yang sudah kedaluwarsa.']);
            }

            $started = now()->setMicrosecond(0);
            $workflow['started_at'] = $started->toIso8601String();
            $workflow['deadline_at'] = $started->copy()->addHours((int) $data['acc_duration_hours'])->toIso8601String();
            $changes = ['version' => $current->version + 1];

            if ($activating) {
                $workflow['cycle'] = (string) Str::uuid();
                if (isset($review['path']) && Storage::disk('local')->exists($review['path'])) {
                    $review['cycle'] = $workflow['cycle'];
                    $review['token'] = (string) Str::uuid();
                    $workflow['pin'] = Crypt::encryptString((string) random_int(100000, 999999));
                }
            }
            if (isset($review['cycle']) && $review['cycle'] === $workflow['cycle']) {
                $review['deadline'] = Carbon::parse($workflow['deadline_at'])->toDateString();
                $changes['design_review'] = $review;
            }
            $changes['acc_workflow'] = $workflow;
            $current->update($changes);

            return $current;
        }, 3);

        return $request->expectsJson()
            ? response()->json(['ok' => true, 'version' => $current->version, 'acc_timing' => $current->acc_timing])
            : back()->with('success', $activating ? 'ACC dengan PIN diaktifkan. Bagikan tautan baru setelah file desain tersedia.' : 'Durasi ACC diperbarui. Gunakan tautan dan PIN yang sama.');
    }

    public function respond(Request $request, Order $order, string $revision): RedirectResponse
    {
        $review = $this->authorizedReview($request, $order, $revision);
        $rules = [
            'decision' => ['required', Rule::in(['approve', 'revise'])],
            'design_version' => ['nullable', 'string', 'max:64'],
            'recipient' => ['nullable', 'string', 'max:150'],
            'shipping_phone' => ['nullable', 'string', 'max:40'],
            'address' => ['nullable', 'string', 'max:1000'],
            'revision_notes' => ['required_if:decision,revise', 'nullable', 'string', 'max:2000'],
        ];
        if ($request->input('decision') === 'approve') {
            if (isset($review['cycle'])) {
                $rules['signature_image'] = ['required', 'image', 'mimes:png', 'max:512', 'dimensions:max_width=4096,max_height=4096'];
                $rules['recipient'] = ['required', 'string', 'max:150'];
                $rules['address'] = ['required', 'string', 'max:1000'];
                $rules['address_confirmed'] = ['required', 'accepted'];
            }
            foreach (array_keys(config('contoh.design_checklist')) as $item) {
                $rules['checklist.'.$item] = ['required', 'accepted'];
            }
        }
        $validator = Validator::make($request->all(), $rules, [], ['revision_notes' => 'Catatan revisi', 'signature_image' => 'Tanda tangan', 'recipient' => 'Nama lengkap', 'address' => 'Alamat kirim', 'address_confirmed' => 'Konfirmasi alamat kirim']);
        if ($validator->fails()) {
            throw (new ValidationException($validator))->redirectTo($order->designReviewUrl());
        }
        $data = $validator->validated();

        $disk = Storage::disk('local');
        $signature = isset($data['signature_image']) ? $data['signature_image']->store('design-signatures', 'local') : null;
        if ($signature === false) {
            throw ValidationException::withMessages(['signature_image' => 'Tanda tangan gagal disimpan. Coba lagi.'])->redirectTo($order->designReviewUrl());
        }

        try {
            $obsoleteFiles = DB::transaction(function () use ($request, $order, $revision, $data, $disk, $signature): array {
                $current = Order::lockForUpdate()->findOrFail($order->id);
                $review = $this->authorizedReview($request, $current, $revision);
                abort_unless($review['status'] === 'pending' && $current->current_stage === 'ACC', 409);
                // The link survives a new upload, so a page opened earlier may still show the previous file.
                if (isset($review['cycle']) && ! hash_equals($this->designVersion($review), $data['design_version'] ?? '')) {
                    throw ValidationException::withMessages(['design_version' => 'Desain sudah diperbarui. Periksa versi terbaru di halaman ini, lalu kirim keputusan Anda lagi.'])
                        ->redirectTo($order->designReviewUrl());
                }
                abort_unless($review['product'] === $current->product_name && $review['quantity'] === $current->quantity
                    && $review['event_date'] === $current->event_date?->toDateString(), 409, 'Detail order berubah. Hubungi admin untuk tautan ACC terbaru.');

                $approved = $data['decision'] === 'approve';
                abort_if($approved && ! $disk->exists($review['path']), 409, 'File desain tidak tersedia. Hubungi admin.');
                $previous = $current->approved_design_path;
                $workflow = $current->acc_workflow;
                $previousSignature = $workflow['approval']['signature_path'] ?? null;
                $review = array_replace($review, array_intersect_key($data, array_flip(['recipient', 'shipping_phone', 'address'])), [
                    'status' => $approved ? 'approved' : 'revision',
                    'decided_at' => now()->toDateTimeString(),
                    'revision_notes' => $approved ? null : $data['revision_notes'],
                    'checks_confirmed' => $approved ? array_keys(config('contoh.design_checklist')) : [],
                ]);
                if ($approved && $signature) {
                    $workflow['approval'] = [
                        'signature_path' => $signature,
                        'name' => $data['recipient'],
                        'address' => $data['address'],
                        'approved_at' => $review['decided_at'],
                    ];
                }
                $current->update([
                    'design_review' => $review,
                    'acc_workflow' => $workflow,
                    'approved_design_path' => $approved ? $review['path'] : $previous,
                    'current_stage' => $approved ? 'QC' : 'Design',
                    'stage_updated_at' => now(),
                    'design_activity_at' => $approved ? $current->design_activity_at : now(),
                    'version' => $current->version + 1,
                ]);

                return array_filter([
                    $approved && $previous !== $review['path'] ? $previous : null,
                    $approved && $signature ? $previousSignature : null,
                ]);
            }, 3);
        } catch (\Throwable $exception) {
            if ($signature) {
                $disk->delete($signature);
            }

            throw $exception;
        }
        $disk->delete($obsoleteFiles);

        return redirect()->to($request->fullUrl());
    }

    public function preview(Request $request, Order $order, string $revision): StreamedResponse
    {
        $review = $this->authorizedReview($request, $order, $revision);
        $disk = Storage::disk('local');
        abort_unless($disk->exists($review['path']), 404);

        return $disk->response($review['path'], null, ['Content-Type' => $review['mime']]);
    }

    public function approved(Order $order): StreamedResponse
    {
        $disk = Storage::disk('local');
        abort_unless($order->approved_design_path && $disk->exists($order->approved_design_path), 404);

        $extension = pathinfo($order->approved_design_path, PATHINFO_EXTENSION);
        $number = str_replace(['/', '\\'], '-', $order->number);
        $filename = $number.'-desain-acc'.($extension !== '' ? '.'.$extension : '');

        return $disk->download($order->approved_design_path, $filename);
    }

    public function previewSignature(Request $request, Order $order, string $revision): StreamedResponse
    {
        $this->authorizedReview($request, $order, $revision);
        abort_unless($order->hasCurrentDesignApproval(), 404);

        return $this->signature($order, inline: true);
    }

    public function signature(Order $order, bool $inline = false): StreamedResponse
    {
        $path = $order->acc_workflow['approval']['signature_path'] ?? null;
        $disk = Storage::disk('local');
        abort_unless($path && $disk->exists($path), 404);

        return $inline
            ? $disk->response($path, 'tanda-tangan-acc.png', ['Content-Type' => 'image/png'])
            : $disk->download($path, 'tanda-tangan-acc.png');
    }

    /** Identifies the file a customer page was opened with. */
    private function designVersion(array $review): string
    {
        return substr(hash('sha256', $review['path']), 0, 16);
    }

    private function authorizedReview(Request $request, Order $order, string $revision): array
    {
        $review = $this->review($order, $revision);
        abort_if(isset($review['cycle']) && ! $this->isUnlocked($request, $order), 403, 'Masukkan PIN persetujuan desain terlebih dahulu.');

        return $review;
    }

    private function isUnlocked(Request $request, Order $order): bool
    {
        $review = $order->design_review;

        return $request->session()->get('acc_access.'.$review['token']) === $order->acc_workflow['deadline_at'];
    }

    private function review(Order $order, string $revision): array
    {
        $review = $order->design_review;
        abort_unless($review && hash_equals($review['token'], $revision), 404);
        $workflow = $order->acc_workflow;
        if ($workflow !== null || isset($review['cycle'])) {
            abort_unless(isset($review['cycle'], $workflow['cycle'], $workflow['deadline_at'])
                && $review['cycle'] === $workflow['cycle'], 404);
            abort_if(now()->gte(Carbon::parse($workflow['deadline_at'])), 403, 'Tenggat ACC sudah lewat. Hubungi admin Contoh untuk membuka kembali akses.');
        }

        return $review;
    }
}
