<?php

namespace Database\Seeders;

use App\Billing\Subscriptions;
use App\Enums\ActivityType;
use App\Enums\BoardIcon;
use App\Enums\CardPriority;
use App\Enums\LabelColour;
use App\Enums\Role;
use App\Models\Board;
use App\Models\Card;
use App\Models\CardActivity;
use App\Models\CardComment;
use App\Models\ChecklistItem;
use App\Models\Client;
use App\Models\Label;
use App\Models\Membership;
use App\Models\Plan;
use App\Models\Swimlane;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

/**
 * Development only: fills the "My Kanban" client with believable boards, cards, people and history for
 * screenshots of the landing page. Run it once with
 * `php artisan db:seed --class=ScreenshotDemoSeeder`. It refuses to run if the client already has boards.
 * Demo people sign in with the password "password".
 */
class ScreenshotDemoSeeder extends Seeder
{
    public const CLIENT_NAME = 'My Kanban';

    /**
     * @var array<string, array{name: string, email: string, role: Role}>
     */
    private const PEOPLE = [
        'thandi' => ['name' => 'Thandi Nkosi', 'email' => 'thandi@example.com', 'role' => Role::Admin],
        'pieter' => ['name' => 'Pieter van der Merwe', 'email' => 'pieter@example.com', 'role' => Role::Member],
        'aisha' => ['name' => 'Aisha Patel', 'email' => 'aisha@example.com', 'role' => Role::Member],
        'sipho' => ['name' => 'Sipho Dlamini', 'email' => 'sipho@example.com', 'role' => Role::Member],
        'lerato' => ['name' => 'Lerato Mokoena', 'email' => 'lerato@example.com', 'role' => Role::Member],
    ];

    /** @var array<string, User> */
    private array $people = [];

    private CarbonImmutable $now;

    public function run(Subscriptions $subscriptions): void
    {
        $client = Client::query()->where('name', self::CLIENT_NAME)->first()
            ?? throw new RuntimeException('Create a client called "'.self::CLIENT_NAME.'" first.');

        if ($client->boards()->exists()) {
            throw new RuntimeException(self::CLIENT_NAME.' already has boards; this seeder only fills an empty client.');
        }

        mt_srand(20261203);
        $this->now = CarbonImmutable::now();

        DB::transaction(function () use ($client): void {
            $this->seedPeople($client);

            foreach ($this->boards() as $board) {
                $this->seedBoard($client, $board);
            }
        });

        // Team, so no plan limits or upgrade banners show in the screenshots.
        $administrator = User::query()->where('is_platform_admin', true)->first() ?? $this->people['thandi'];
        $subscriptions->setManually($client, Plan::query()->where('code', Plan::TEAM)->firstOrFail(), count(self::PEOPLE), $administrator);
    }

    private function seedPeople(Client $client): void
    {
        foreach (self::PEOPLE as $key => $person) {
            $user = User::query()->firstOrNew(['email' => $person['email']]);

            if (! $user->exists) {
                $user->fill(['name' => $person['name'], 'password' => Hash::make('password'), 'timezone' => 'Africa/Johannesburg']);
                $user->forceFill(['email_verified_at' => $this->now])->save();
            }

            Membership::query()->firstOrNew(['client_id' => $client->getKey(), 'user_id' => $user->getKey()])
                ->forceFill(['client_id' => $client->getKey(), 'user_id' => $user->getKey(), 'role' => $person['role']])
                ->save();

            $this->people[$key] = $user;
        }
    }

    /**
     * @param  array{name: string, description: string, icon: BoardIcon, colour: LabelColour, swimlanes: list<string>, labels: array<string, LabelColour>, cards: list<array<int, mixed>>}  $spec
     */
    private function seedBoard(Client $client, array $spec): void
    {
        $owner = $this->people['thandi'];
        $createdAt = $this->now->subDays(75);

        $board = new Board(['name' => $spec['name'], 'description' => $spec['description'], 'icon' => $spec['icon'], 'colour' => $spec['colour']]);
        $board->forceFill(['client_id' => $client->getKey(), 'created_by' => $owner->getKey(), 'created_at' => $createdAt])->save();
        $board->admins()->attach($owner->getKey(), ['client_id' => $client->getKey()]);

        foreach ($this->people as $person) {
            $board->addMember($person);
        }

        $swimlanes = [];
        foreach ($spec['swimlanes'] as $index => $name) {
            $swimlane = $board->swimlanes()->make(['name' => $name]);
            $swimlane->forceFill(['client_id' => $client->getKey(), 'position' => ($index + 1) * Swimlane::POSITION_GAP, 'created_at' => $createdAt])->save();
            $swimlanes[] = $swimlane;
        }
        $board->forceFill(['done_swimlane_id' => end($swimlanes)->getKey()])->save();

        $labels = [];
        foreach ($spec['labels'] as $name => $colour) {
            $label = $board->labels()->make(['name' => $name, 'colour' => $colour]);
            $label->forceFill(['client_id' => $client->getKey()])->save();
            $labels[$name] = $label;
        }

        $positions = [];
        foreach ($spec['cards'] as $card) {
            $this->seedCard($board, $swimlanes, $labels, $positions, ...$card);
        }
    }

    /**
     * @param  list<Swimlane>  $swimlanes
     * @param  array<string, Label>  $labels
     * @param  array<int, int>  $positions
     * @param  list<string>  $labelNames
     * @param  list<string>  $assignees
     * @param  list<array{0: string, 1: bool}>  $checklist
     * @param  list<array{0: string, 1: string}>  $comments
     */
    private function seedCard(
        Board $board,
        array $swimlanes,
        array $labels,
        array &$positions,
        string $title,
        int $lane,
        ?CardPriority $priority = null,
        array $labelNames = [],
        array $assignees = [],
        ?int $dueInDays = null,
        array $checklist = [],
        array $comments = [],
        ?string $description = null,
    ): void {
        $creatorKey = $assignees[0] ?? 'thandi';
        $creator = $this->people[array_rand([$creatorKey => 1, 'thandi' => 1])];
        $createdAt = $this->now->subDays(mt_rand(4, 60))->setTime(mt_rand(8, 16), mt_rand(0, 59));
        $startLane = min($lane, mt_rand(0, 1));

        // Moves are spread evenly between creation and a day or two ago.
        $lastMoveAt = $this->now->subHours(mt_rand(3, 60));
        $moves = [];
        for ($step = $startLane + 1; $step <= $lane; $step++) {
            $fraction = ($step - $startLane) / ($lane - $startLane + 0.3);
            $moves[$step] = $createdAt->addSeconds((int) ($createdAt->diffInSeconds($lastMoveAt) * $fraction));
        }
        $enteredAt = $moves === [] ? $createdAt : end($moves);

        $positions[$lane] = ($positions[$lane] ?? 0) + Card::POSITION_GAP;

        $card = new Card(['title' => $title, 'description' => $description, 'due_on' => $dueInDays === null ? null : $this->now->addDays($dueInDays)->toDateString()]);
        $card->forceFill([
            'client_id' => $board->client_id,
            'board_id' => $board->getKey(),
            'swimlane_id' => $swimlanes[$lane]->getKey(),
            'swimlane_entered_at' => $enteredAt,
            'priority' => $priority ?? CardPriority::Medium,
            'position' => $positions[$lane],
            'created_by' => $creator->getKey(),
            'created_at' => $createdAt,
            'updated_at' => $enteredAt,
        ])->save();

        $this->activity($card, ActivityType::Created, $creator, ['swimlane' => $swimlanes[$startLane]->name], $createdAt);

        $pivot = fn (User $user, CarbonImmutable $at): array => ['client_id' => $card->client_id, 'card_id' => $card->getKey(), 'user_id' => $user->getKey(), 'created_at' => $at, 'updated_at' => $at];
        DB::table('card_followers')->insert($pivot($creator, $createdAt));

        foreach ($labelNames as $name) {
            $at = $createdAt->addMinutes(5);
            DB::table('card_label')->insert(['client_id' => $card->client_id, 'card_id' => $card->getKey(), 'label_id' => $labels[$name]->getKey(), 'created_at' => $at, 'updated_at' => $at]);
            $this->activity($card, ActivityType::LabelAdded, $creator, ['name' => $name], $at);
        }

        foreach ($assignees as $key) {
            $at = $createdAt->addMinutes(10);
            DB::table('card_assignees')->insert($pivot($this->people[$key], $at));
            if (! $this->people[$key]->is($creator)) {
                DB::table('card_followers')->insert($pivot($this->people[$key], $at));
            }
            $this->activity($card, ActivityType::Assigned, $creator, ['name' => $this->people[$key]->name], $at);
        }

        if ($priority !== null && $priority !== CardPriority::Medium) {
            $this->activity($card, ActivityType::PriorityChanged, $creator, ['from' => CardPriority::Medium->name, 'to' => $priority->name], $createdAt->addMinutes(12));
        }

        foreach ($checklist as $index => [$body, $done]) {
            $item = (new ChecklistItem(['body' => $body]))->forceFill([
                'client_id' => $card->client_id,
                'card_id' => $card->getKey(),
                'position' => ($index + 1) * ChecklistItem::POSITION_GAP,
                'completed_at' => $done ? $createdAt->addSeconds((int) ($createdAt->diffInSeconds($enteredAt) * 0.8)) : null,
                'created_at' => $createdAt->addMinutes(15),
            ]);
            $item->save();
        }

        foreach ($moves as $step => $at) {
            $mover = $this->people[$assignees[0] ?? 'thandi'];
            $this->activity($card, ActivityType::Moved, $mover, ['from' => $swimlanes[$step - 1]->name, 'to' => $swimlanes[$step]->name], $at);
        }

        foreach ($comments as $index => [$key, $body]) {
            $at = $createdAt->addSeconds((int) ($createdAt->diffInSeconds($this->now) * (0.3 + 0.25 * $index)));
            $comment = (new CardComment(['body' => $body]))->forceFill([
                'client_id' => $card->client_id,
                'card_id' => $card->getKey(),
                'user_id' => $this->people[$key]->getKey(),
                'created_at' => $at,
                'updated_at' => $at,
            ]);
            $comment->save();
            $this->activity($card, ActivityType::Commented, $this->people[$key], ['comment_id' => $comment->getKey()], $at);
        }
    }

    /**
     * Written directly rather than through Card::recordActivity, so nobody is emailed about seeded history.
     *
     * @param  array<string, mixed>  $data
     */
    private function activity(Card $card, ActivityType $type, User $user, array $data, CarbonImmutable $at): void
    {
        (new CardActivity)->forceFill([
            'client_id' => $card->client_id,
            'board_id' => $card->board_id,
            'card_id' => $card->getKey(),
            'user_id' => $user->getKey(),
            'type' => $type,
            'data' => $data,
            'created_at' => $at,
        ])->save();
    }

    /**
     * Cards: title, swimlane index, priority, labels, assignees, due in days, checklist, comments, description.
     *
     * @return list<array{name: string, description: string, icon: BoardIcon, colour: LabelColour, swimlanes: list<string>, labels: array<string, LabelColour>, cards: list<array<int, mixed>>}>
     */
    private function boards(): array
    {
        $high = CardPriority::High;
        $critical = CardPriority::Critical;
        $medium = CardPriority::Medium;
        $low = CardPriority::Low;

        return [
            [
                'name' => 'Website relaunch',
                'description' => 'New company website, live before the end of January.',
                'icon' => BoardIcon::GlobeAlt,
                'colour' => LabelColour::Teal,
                'swimlanes' => ['Backlog', 'To do', 'In progress', 'Review', 'Done'],
                'labels' => ['Design' => LabelColour::Purple, 'Content' => LabelColour::Blue, 'Development' => LabelColour::Teal, 'Bug' => LabelColour::Red, 'SEO' => LabelColour::Green],
                'cards' => [
                    ['Blog with categories and search', 0, $low, ['Development'], [], null],
                    ['Customer stories page', 0, null, ['Content', 'Design'], ['lerato'], null],
                    ['Newsletter sign-up in the footer', 0, $low, ['Development'], [], null],
                    ['Write About us copy', 1, $medium, ['Content'], ['lerato'], 9, [['First draft', true], ['Team photos and bios', false], ['Sign-off from Thandi', false]]],
                    ['Set up 301 redirects from the old site', 1, $high, ['SEO', 'Development'], ['sipho'], 14, [], [['aisha', 'I have exported the old sitemap. 142 URLs, most map one to one.']]],
                    ['Cookie consent banner', 1, $medium, ['Development'], ['sipho'], 20],
                    ['Build the pricing page', 2, $high, ['Development', 'Design'], ['sipho', 'aisha'], 4,
                        [['Plan cards', true], ['Monthly or yearly switch', true], ['FAQ section', false], ['Mobile layout', false]],
                        [['aisha', 'Designs are in the shared folder. The yearly toggle should default to monthly.'], ['sipho', 'Cards and toggle done. Starting on the FAQ tomorrow.']],
                        '<p>Show the four plans side by side with prices from the billing system.</p><ul><li>Highlight the Team plan</li><li>Prices include VAT</li></ul>'],
                    ['Home page hero illustration', 2, $medium, ['Design'], ['aisha'], 2, [['Sketches', true], ['Colour version', true], ['Export SVG', false]]],
                    ['Contact form sends to the wrong inbox', 2, $critical, ['Bug'], ['pieter'], -1, [], [['thandi', 'Clients have been emailing since Monday without a reply. Please prioritise.'], ['pieter', 'Found it: the staging address was still in the config. Fix going out today.']]],
                    ['Meta titles and descriptions', 3, $medium, ['SEO', 'Content'], ['lerato'], 6, [['Home', true], ['Services', true], ['Pricing', true], ['Contact', false]]],
                    ['Navigation menu on mobile', 3, $high, ['Development', 'Design'], ['sipho'], 1, [], [['aisha', 'Looks great. Can the menu close when a link is tapped?']]],
                    ['Choose the font pairing', 4, $medium, ['Design'], ['aisha'], null],
                    ['Agree the sitemap', 4, $high, ['Content'], ['thandi', 'lerato'], null, [['Draft', true], ['Review with sales', true], ['Final', true]]],
                    ['Set up hosting and SSL', 4, $high, ['Development'], ['pieter'], null],
                    ['Logo files in every format', 4, $low, ['Design'], ['aisha'], null],
                    ['Fix image sizes on the team page', 4, $medium, ['Bug'], ['sipho'], null],
                    ['Google Analytics and Search Console', 4, $medium, ['SEO'], ['pieter'], null],
                ],
            ],
            [
                'name' => 'Marketing campaigns',
                'description' => 'Campaign planning for the first quarter.',
                'icon' => BoardIcon::Megaphone,
                'colour' => LabelColour::Orange,
                'swimlanes' => ['Ideas', 'Planned', 'In production', 'Scheduled', 'Done'],
                'labels' => ['Social' => LabelColour::Blue, 'Email' => LabelColour::Purple, 'Video' => LabelColour::Red, 'Blog' => LabelColour::Green],
                'cards' => [
                    ['Customer webinar series', 0, null, ['Video'], [], null],
                    ['Partner co-marketing ideas', 0, $low, [], ['thandi'], null],
                    ['January newsletter', 1, $medium, ['Email'], ['lerato'], 12, [['Topics', true], ['Copy', false], ['Design', false], ['Test send', false]]],
                    ['Year in review blog post', 1, $medium, ['Blog'], ['lerato'], 8],
                    ['Product demo video', 2, $high, ['Video'], ['aisha', 'pieter'], 5, [['Script', true], ['Record screens', true], ['Voice-over', false], ['Edit', false]], [['pieter', 'Screen recordings are uploaded. 6 minutes before editing.']]],
                    ['Holiday social posts', 2, $high, ['Social'], ['lerato'], 3, [['Copy for 10 posts', true], ['Images', false]]],
                    ['Launch announcement email', 3, $critical, ['Email'], ['thandi'], 10],
                    ['LinkedIn launch carousel', 3, $medium, ['Social'], ['aisha'], 10],
                    ['Black Friday campaign', 4, $high, ['Email', 'Social'], ['lerato', 'thandi'], null],
                    ['Case study: Ubuntu Logistics', 4, $medium, ['Blog'], ['lerato'], null],
                    ['November newsletter', 4, $medium, ['Email'], ['lerato'], null],
                ],
            ],
            [
                'name' => 'Office move',
                'description' => 'Moving to the new Rosebank office in February.',
                'icon' => BoardIcon::Truck,
                'colour' => LabelColour::Blue,
                'swimlanes' => ['To do', 'Doing', 'Done'],
                'labels' => ['Facilities' => LabelColour::Grey, 'IT' => LabelColour::Teal, 'Admin' => LabelColour::Yellow],
                'cards' => [
                    ['Book the movers', 0, $high, ['Admin'], ['thandi'], 16],
                    ['Order new desks and chairs', 0, $medium, ['Facilities'], ['pieter'], 22, [['Measure the floor plan', false], ['Get three quotes', false]]],
                    ['Change of address notices', 0, $low, ['Admin'], ['lerato'], 30],
                    ['Fibre installation', 1, $critical, ['IT'], ['pieter'], 7, [['Choose provider', true], ['Site survey', true], ['Installation date', false]], [['pieter', 'Installer confirmed for the 10th, morning slot.']]],
                    ['Access cards for everyone', 1, $medium, ['Facilities', 'Admin'], ['sipho'], 11],
                    ['Sign the lease', 2, $critical, ['Admin'], ['thandi'], null],
                    ['Floor plan and seating', 2, $medium, ['Facilities'], ['thandi', 'aisha'], null],
                    ['Wi-Fi survey of the new office', 2, $medium, ['IT'], ['pieter'], null],
                ],
            ],
        ];
    }
}
