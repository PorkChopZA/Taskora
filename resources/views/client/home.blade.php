<x-layouts.dashboard :title="$client->name">
    <x-slot:leading>
        <x-avatar :name="auth()->user()->name" size="lg" />
        <div class="min-w-0">
            <p class="truncate text-sm font-semibold text-ink">{{ auth()->user()->name }}</p>
            <p class="truncate text-xs font-medium text-ink-muted">Welcome back to {{ $client->name }}</p>
        </div>
    </x-slot:leading>

    <x-slot:actions>
        <x-button variant="icon" title="Coming soon">
            <x-icon name="magnifying-glass" class="size-4" />
            <span class="sr-only">Search</span>
        </x-button>
        <x-button variant="icon" title="Coming soon">
            <x-icon name="bell" class="size-4" />
            <span class="sr-only">Notifications</span>
        </x-button>
        <x-button title="Coming soon">
            <x-icon name="calendar" class="size-4" />
            Schedule
        </x-button>
        <x-button variant="primary" title="Coming soon">
            <x-icon name="plus" class="size-4" />
            New task
        </x-button>
    </x-slot:actions>

    @if (session('status'))
        <x-alert class="mb-4">{{ session('status') }}</x-alert>
    @endif

    <p class="mb-4 flex items-center gap-2 rounded-lg bg-warning-soft px-3 py-2 text-xs text-ink">
        <x-icon name="exclamation-triangle" class="size-4 text-warning" />
        Sample data. This page previews the dashboard design, and none of the tasks or figures are real.
    </p>

    <div class="columns-1 gap-4 sm:columns-2 lg:columns-3">
        {{-- Tasks completed --}}
        <div class="mb-4 break-inside-avoid">
            <x-card title="Tasks completed" icon="chart-bar">
                <x-slot:action>
                    <x-button size="sm" title="Coming soon">Details</x-button>
                </x-slot:action>

                <div class="flex justify-between gap-4">
                    <div class="space-y-4">
                        <div>
                            <p class="text-sm font-medium text-ink">{{ $completed['count'] }} tasks</p>
                            <p class="text-xs">Completed this week</p>
                        </div>
                        <div class="flex items-center gap-1">
                            <div class="flex ps-0.5">
                                @foreach ($completed['contributors'] as $person)
                                    <x-avatar :name="$person" size="xs" stacked class="-ms-0.5" />
                                @endforeach
                            </div>
                            <p class="text-xxs">{{ $completed['contributorCount'] }} contributors</p>
                        </div>
                    </div>

                    @php($busiestDay = max($completed['days']))
                    <div class="flex h-20 items-end gap-1.5" role="img" aria-label="Tasks completed per day over the last 7 days: {{ implode(', ', $completed['days']) }}">
                        @foreach ($completed['days'] as $day)
                            <div
                                @class(['w-3 rounded-sm', 'bg-primary' => $loop->odd === false, 'bg-primary/60' => $loop->odd])
                                style="height: {{ round($day / $busiestDay * 100) }}%"
                            ></div>
                        @endforeach
                    </div>
                </div>
            </x-card>
        </div>

        {{-- Sprint progress --}}
        <div class="mb-4 break-inside-avoid">
            <x-card title="Sprint progress" icon="document-text">
                <x-slot:action>
                    <x-button size="sm" title="Coming soon">See all</x-button>
                </x-slot:action>

                <div class="flex items-center gap-4">
                    <x-radial-progress :value="$sprint['progress']" label="{{ $sprint['progress'] }}% of the sprint done" />
                    <div class="space-y-1">
                        <p class="text-sm font-medium text-ink">{{ $sprint['name'] }}</p>
                        <p class="text-xs">{{ $sprint['detail'] }}</p>
                        <span class="text-xs font-medium text-primary underline" title="Coming soon">Open sprint board</span>
                    </div>
                </div>
            </x-card>
        </div>

        {{-- Team activity --}}
        <div class="mb-4 break-inside-avoid">
            <x-card title="Team activity" icon="chat-bubble-left-right">
                <x-slot:action>
                    <x-button size="sm" title="Coming soon">See all</x-button>
                </x-slot:action>

                <x-tabs id="activity" :tabs="array_keys($activity)" label="Team activity" />

                @foreach (array_values($activity) as $index => $entries)
                    <x-tab-panel id="activity" :index="$index" class="divide-y divide-line">
                        @foreach ($entries as $entry)
                            <div class="flex items-center gap-2 py-3">
                                <x-avatar :name="$entry['person']" />
                                <div class="min-w-0">
                                    <p class="truncate text-xs">{{ $entry['person'] }}</p>
                                    <p class="text-sm text-ink">{{ $entry['text'] }}</p>
                                </div>
                            </div>
                        @endforeach
                    </x-tab-panel>
                @endforeach
            </x-card>
        </div>

        {{-- Time tracker --}}
        <div class="mb-4 break-inside-avoid">
            <x-card title="Time tracker" icon="clock">
                <x-slot:action>
                    <x-button size="sm" title="Coming soon">
                        <x-icon name="clock" class="size-3.5" />
                        History
                    </x-button>
                </x-slot:action>

                <div class="overflow-hidden rounded-lg border border-line">
                    <div class="flex items-center justify-between bg-surface-muted px-2 py-1.5 text-sm text-ink">
                        <span class="flex items-center gap-2">
                            <x-icon name="folder" class="size-4 text-primary" />
                            {{ $timer['project'] }}
                        </span>
                        <x-icon name="chevron-down" class="size-4 text-ink-muted" />
                    </div>
                    <div class="space-y-2 py-4 text-center">
                        <p class="text-xs">Awaiting</p>
                        <p class="text-2xl font-semibold text-ink">
                            {{ $timer['elapsed'][0] }} : {{ $timer['elapsed'][1] }} : <span class="text-ink-subtle">{{ $timer['elapsed'][2] }}</span>
                        </p>
                        <p class="flex items-center justify-center gap-1 text-xs font-medium text-primary" title="Coming soon">
                            <x-icon name="play" class="size-4" />
                            Start time tracker
                        </p>
                    </div>
                </div>

                <p class="mt-4 mb-3 text-xs text-ink-subtle">Previous tasks</p>
                <ul class="space-y-3">
                    @foreach ($timer['recent'] as $entry)
                        <li class="flex items-center justify-between gap-2">
                            <div class="flex min-w-0 items-center gap-2">
                                <span class="flex size-9 shrink-0 items-center justify-center rounded-full border border-line text-primary">
                                    <x-icon name="clock" class="size-4" />
                                </span>
                                <div class="min-w-0">
                                    <p class="truncate text-sm text-ink">{{ $entry['task'] }}</p>
                                    <p class="text-xs">{{ $entry['duration'] }}</p>
                                </div>
                            </div>
                            <x-button variant="icon" title="Coming soon">
                                <x-icon name="ellipsis-vertical" class="size-4" />
                                <span class="sr-only">More for {{ $entry['task'] }}</span>
                            </x-button>
                        </li>
                    @endforeach
                </ul>
            </x-card>
        </div>

        {{-- My tasks --}}
        <div class="mb-4 break-inside-avoid">
            <x-card title="My tasks" icon="clipboard-document-check">
                <x-slot:action>
                    <x-button size="sm" title="Coming soon">
                        <x-icon name="plus" class="size-3.5" />
                        Add new
                    </x-button>
                </x-slot:action>

                <ul class="divide-y divide-line">
                    @foreach ($myTasks as $task)
                        <li class="flex gap-2 py-3 first:pt-0 last:pb-0">
                            <span class="mt-0.5 size-4 shrink-0 rounded-full border-2 border-line" aria-hidden="true"></span>
                            <div class="min-w-0 grow space-y-2">
                                <div>
                                    <p class="text-sm font-medium text-ink">{{ $task['title'] }}</p>
                                    <p class="text-xs">{{ $task['detail'] }}</p>
                                </div>
                                <div class="flex items-center justify-between gap-2">
                                    <div class="flex flex-wrap gap-1">
                                        @foreach ($task['chips'] as [$chip, $tone])
                                            <x-chip :tone="$tone">{{ $chip }}</x-chip>
                                        @endforeach
                                    </div>
                                    <span class="flex items-center gap-1 text-xxs">
                                        <x-icon name="calendar" class="size-3.5" />
                                        {{ $task['due'] }}
                                    </span>
                                </div>
                            </div>
                        </li>
                    @endforeach
                </ul>
            </x-card>
        </div>

        {{-- Team status --}}
        <div class="mb-4 break-inside-avoid">
            <x-card title="Team status" icon="computer-desktop">
                <x-slot:action>
                    <x-button size="sm" title="Coming soon">See all</x-button>
                </x-slot:action>

                <div class="space-y-3">
                    <p class="text-xs text-ink-subtle">Off today</p>
                    @foreach ($teamStatus['off'] as $member)
                        <div class="flex items-center justify-between gap-2">
                            <div class="flex min-w-0 items-center gap-2">
                                <x-avatar :name="$member['person']" />
                                <div class="min-w-0 font-medium">
                                    <p class="truncate text-sm text-ink">{{ $member['person'] }}</p>
                                    <p class="truncate text-xs">{{ $member['role'] }}</p>
                                </div>
                            </div>
                            <x-chip>
                                <x-icon name="minus-circle" class="size-3.5" />
                                Off
                            </x-chip>
                        </div>
                    @endforeach

                    <hr class="border-line">

                    <p class="text-xs text-ink-subtle">Away</p>
                    @foreach ($teamStatus['away'] as $member)
                        <div class="flex items-center justify-between gap-2">
                            <div class="flex min-w-0 items-center gap-2">
                                <x-avatar :name="$member['person']" />
                                <div class="min-w-0 font-medium">
                                    <p class="truncate text-sm text-ink">{{ $member['person'] }}</p>
                                    <p class="truncate text-xs">{{ $member['role'] }}</p>
                                </div>
                            </div>
                            <x-chip tone="warning" title="Away for {{ $member['minutes'] }} minutes">
                                <x-icon name="clock" class="size-3.5" />
                                {{ $member['minutes'] }}m
                            </x-chip>
                        </div>
                    @endforeach
                </div>
            </x-card>
        </div>

        {{-- Current project --}}
        <div class="mb-4 break-inside-avoid">
            <x-card title="Current project" icon="bolt">
                <x-slot:action>
                    <x-button size="sm" title="Coming soon">Details</x-button>
                </x-slot:action>

                <div class="space-y-4">
                    <div class="space-y-2">
                        <p class="text-xs text-ink-subtle">Project name</p>
                        <div class="flex flex-wrap items-center gap-2">
                            <x-icon name="folder" class="size-4 text-primary" />
                            <p class="text-sm font-medium text-ink">{{ $project['name'] }}</p>
                            <x-chip tone="warning">
                                <x-icon name="clock" class="size-3.5" />
                                {{ $project['status'] }}
                            </x-chip>
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-4">
                        <div class="space-y-2">
                            <p class="text-xs text-ink-subtle">Project manager</p>
                            <div class="flex min-w-0 items-center gap-2">
                                <x-avatar :name="$project['manager']" size="xs" />
                                <p class="truncate text-sm font-medium text-ink">{{ $project['manager'] }}</p>
                            </div>
                        </div>
                        <div class="space-y-2">
                            <p class="text-xs text-ink-subtle">Tech lead</p>
                            <div class="flex min-w-0 items-center gap-2">
                                <x-avatar :name="$project['lead']" size="xs" />
                                <p class="truncate text-sm font-medium text-ink">{{ $project['lead'] }}</p>
                            </div>
                        </div>
                    </div>

                    <div class="space-y-2">
                        <p class="text-xs text-ink-subtle">Team</p>
                        <div class="flex items-center gap-1">
                            <div class="flex ps-0.5">
                                @foreach ($project['team'] as $member)
                                    <x-avatar :name="$member" size="xs" stacked class="-ms-0.5" />
                                @endforeach
                            </div>
                            <p class="text-xxs">+{{ $project['moreMembers'] }} people</p>
                        </div>
                    </div>
                </div>
            </x-card>
        </div>
    </div>
</x-layouts.dashboard>
