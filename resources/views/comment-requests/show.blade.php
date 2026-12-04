{{--
    The card as someone outside the client sees it through a comment request (ADR-38): the reason, then only what
    the sender ticked, then one comment. No sign-in and no app navigation. Times are shown in UTC (x-time).
--}}
@php($senderName = $commentRequest->requester?->name ?? 'Someone')
<x-layouts.app title="Comment requested" class="bg-surface-muted px-4 py-10 sm:py-16">
    <main class="mx-auto flex w-full max-w-2xl flex-col gap-6">
        <div class="flex items-center justify-center gap-2">
            <x-brand-mark />
            <p class="text-sm font-bold text-ink">{{ config('app.name') }}</p>
        </div>

        @if (session('status'))
            <x-alert>{{ session('status') }}</x-alert>
        @endif

        <section class="rounded-card border border-line bg-white px-6 py-6" aria-labelledby="request-heading">
            <h1 id="request-heading" class="text-xl font-semibold text-ink">{{ $senderName }} asks for your comment</h1>
            <p class="mt-1 text-sm">{{ $senderName }} from {{ $commentRequest->client->name }} sent you this card. Their reason:</p>
            <p class="mt-3 rounded-lg bg-surface-muted px-3 py-2 text-sm break-words whitespace-pre-line text-ink">{{ $commentRequest->reason }}</p>
        </section>

        <section class="flex flex-col gap-5 rounded-card border border-line bg-white px-6 py-6" aria-label="The card">
            @if ($commentRequest->show_title)
                <div>
                    <p class="text-xs font-medium text-ink">Card</p>
                    <h2 class="mt-1 text-base font-semibold break-words text-ink">{{ $card->title }}</h2>
                </div>
            @endif

            @if ($commentRequest->show_description)
                <div>
                    <p class="text-xs font-medium text-ink">Description</p>
                    <div class="rich-text mt-1 text-sm">
                        @if ($card->description)
                            {{-- Cleaned on save by App\Casts\SanitizedHtml (ADR-15); the only unescaped output. --}}
                            {!! $card->description !!}
                        @else
                            No description.
                        @endif
                    </div>
                </div>
            @endif

            @if ($commentRequest->show_comments)
                <div>
                    <p class="text-xs font-medium text-ink">Comments</p>
                    @if ($comments->isEmpty())
                        <p class="mt-1 text-sm">No comments yet.</p>
                    @else
                        <ol class="mt-2 flex flex-col gap-3">
                            @foreach ($comments as $entry)
                                @php($name = $entry->isFromOutside() ? 'Someone outside the team' : ($entry->author?->name ?? 'Former member'))
                                <li class="flex gap-2">
                                    <x-avatar :name="$name" />
                                    <div class="min-w-0 grow">
                                        <p class="text-xs"><span class="font-medium text-ink">{{ $name }}</span> · <x-time :at="$entry->created_at" /></p>
                                        <p class="mt-1 rounded-lg bg-surface-muted px-3 py-2 text-sm break-words whitespace-pre-line text-ink">{{ $entry->body }}</p>
                                    </div>
                                </li>
                            @endforeach
                        </ol>
                    @endif
                </div>
            @endif

            @if (! $commentRequest->show_title && ! $commentRequest->show_description && ! $commentRequest->show_comments)
                <p class="text-sm">{{ $senderName }} didn't share the card's details. Their reason above says what they would like your comment on.</p>
            @endif
        </section>

        <section id="your-comment" class="rounded-card border border-line bg-white px-6 py-6" aria-labelledby="your-comment-heading">
            <h2 id="your-comment-heading" class="text-base font-semibold text-ink">Your comment</h2>

            @if ($commentRequest->hasComment())
                <p class="mt-1 text-sm">You have commented, so this card is now read-only for you.</p>
                @if ($commentRequest->comment)
                    <p class="mt-3 rounded-lg bg-surface-muted px-3 py-2 text-sm break-words whitespace-pre-line text-ink">{{ $commentRequest->comment->body }}</p>
                @endif
            @else
                <p class="mt-2 rounded-lg bg-warning-soft px-3 py-2 text-sm text-ink">
                    <span class="font-semibold">You can comment once.</span> After you send it, this card is read-only for you and you can't change or add to your comment.
                </p>
                <form method="POST" action="{{ route('comment-requests.store', $token) }}" class="mt-4 flex flex-col gap-3">
                    @csrf
                    <x-form.textarea name="body" label="Comment" rows="5" maxlength="{{ App\Models\CardComment::MAX_LENGTH }}" required />
                    <div>
                        <x-button type="submit" variant="primary">Send my one comment</x-button>
                    </div>
                </form>
            @endif
        </section>

        <p class="text-center text-xs">This link works until <x-time :at="$commentRequest->expires_at" format="j F Y" />.</p>
    </main>
</x-layouts.app>
