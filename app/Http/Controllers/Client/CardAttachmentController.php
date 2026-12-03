<?php

namespace App\Http\Controllers\Client;

use App\Billing\PlanLimits;
use App\Enums\ActivityType;
use App\Http\Controllers\Controller;
use App\Models\Attachment;
use App\Models\Board;
use App\Models\Card;
use App\Models\Client;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Files attached to cards (ADR-36): screenshots and images, PDFs and office documents, up to 10 MB each (or UPLOADS_MAX_MB), on plans
 * with file_uploads. Files go to the uploads disk (the i2w-taskboard bucket when live). Downloading is open to
 * everyone who sees the board, so files stay reachable after a downgrade.
 */
class CardAttachmentController extends Controller
{
    public function store(Request $request, Client $client, Board $board, Card $card, PlanLimits $limits): JsonResponse|RedirectResponse
    {
        Gate::authorize('updateContents', $board);
        abort_if($card->isArchived(), 404);

        if (! $limits->has($client, 'file_uploads')) {
            throw ValidationException::withMessages([
                'file' => "Attachments aren't included in {$client->name}'s plan. A client administrator can change the plan.",
            ])->errorBag('attachments');
        }

        /** @var UploadedFile $file */
        $file = $request->validateWithBag('attachments', [
            'file' => [
                'required',
                'file',
                'max:'.Attachment::maxKilobytes(),
                'mimes:'.implode(',', Attachment::EXTENSIONS),
                'extensions:'.implode(',', Attachment::EXTENSIONS),
            ],
        ], [
            'file.required' => 'Choose a file to attach.',
            'file.max' => 'Files can be up to '.Attachment::maxMegabytes().' MB.',
            'file.mimes' => 'Only screenshots and images, PDFs and office documents can be attached.',
            'file.extensions' => 'Only screenshots and images, PDFs and office documents can be attached.',
        ])['file'];

        $attachment = new Attachment;
        $attachment->forceFill([
            'id' => (string) Str::uuid7(),
            'client_id' => $card->client_id,
            'card_id' => $card->getKey(),
            'uploaded_by' => $request->user()->getKey(),
            'original_name' => Str::limit(basename($file->getClientOriginalName()), 250, ''),
            'mime_type' => (string) $file->getMimeType(),
            'size_bytes' => (int) $file->getSize(),
        ]);
        $attachment->path = Attachment::pathFor($card, $attachment->id, Str::lower($file->getClientOriginalExtension()));

        $this->write($file, $attachment);

        try {
            DB::transaction(function () use ($request, $card, $attachment): void {
                $attachment->save();
                $card->recordActivity(ActivityType::AttachmentAdded, $request->user(), ['name' => $attachment->original_name]);
            });
        } catch (Throwable $exception) {
            $this->disk()->delete($attachment->path);

            throw $exception;
        }

        return $this->savedOnCard($request, $board, $card, "Attached {$attachment->original_name}.", '#attachments');
    }

    /**
     * Download the file, or with ?preview=1 show an image inline. Live, this redirects to a link to the bucket
     * that works for a few minutes; locally the file is sent from disk.
     */
    public function show(Request $request, Client $client, Board $board, Card $card, Attachment $attachment): Response
    {
        Gate::authorize('view', $board);

        $inline = $request->boolean('preview') && $attachment->isImage();
        $disposition = HeaderUtils::makeDisposition(
            $inline ? HeaderUtils::DISPOSITION_INLINE : HeaderUtils::DISPOSITION_ATTACHMENT,
            $attachment->original_name,
            Str::ascii($attachment->original_name) ?: 'attachment',
        );

        if (config('filesystems.disks.'.Attachment::DISK.'.driver') === 's3') {
            return redirect()->away($this->disk()->temporaryUrl($attachment->path, now()->addMinutes(Attachment::LINK_MINUTES), [
                'ResponseContentDisposition' => $disposition,
                'ResponseContentType' => $attachment->mime_type,
            ]));
        }

        abort_unless($this->disk()->exists($attachment->path), 404);

        return $this->disk()->response($attachment->path, $attachment->original_name, [
            'Content-Type' => $attachment->mime_type,
            'Content-Disposition' => $disposition,
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function destroy(Request $request, Client $client, Board $board, Card $card, Attachment $attachment): JsonResponse|RedirectResponse
    {
        Gate::authorize('delete', $attachment);

        DB::transaction(function () use ($request, $card, $attachment): void {
            $attachment->delete();
            $card->recordActivity(ActivityType::AttachmentRemoved, $request->user(), ['name' => $attachment->original_name]);
        });

        try {
            $this->disk()->delete($attachment->path);
        } catch (Throwable $exception) {
            // The row is gone, so nobody can reach the file; an orphaned object is only wasted space.
            report($exception);
        }

        return $this->savedOnCard($request, $board, $card, "Removed {$attachment->original_name}.", '#attachments');
    }

    private function write(UploadedFile $file, Attachment $attachment): void
    {
        try {
            $this->disk()->putFileAs(dirname($attachment->path), $file, basename($attachment->path), [
                'visibility' => 'private',
                'ContentType' => $attachment->mime_type,
            ]);
        } catch (Throwable $exception) {
            report($exception);

            throw ValidationException::withMessages([
                'file' => 'The file could not be saved. Try again in a moment.',
            ])->errorBag('attachments');
        }
    }

    private function disk(): FilesystemAdapter
    {
        return Storage::disk(Attachment::DISK);
    }
}
