<?php

namespace Tests\Feature\Client;

use App\Models\Board;
use App\Models\Card;
use App\Models\Client;
use App\Models\Membership;
use App\Models\Swimlane;
use App\Models\User;
use Dom\HTMLDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Card IDs (ADR-18): random 8-digit numbers used in card addresses, with access checked first.
 */
class CardNumberTest extends TestCase
{
    use RefreshDatabase;

    private Client $client;

    private Board $board;

    private Card $card;

    private User $member;

    protected function setUp(): void
    {
        parent::setUp();

        $this->client = Client::factory()->onPlan('team')->create(['slug' => 'acme']);
        $this->board = Board::factory()->for($this->client)->create();
        $this->card = Card::factory()->for(Swimlane::factory()->for($this->board))->create(['title' => 'Write brief']);
        $this->member = Membership::factory()->for($this->client)->onBoards($this->board)->create()->user;
    }

    public function test_new_cards_get_different_8_digit_numbers(): void
    {
        $numbers = Card::factory()->count(30)->for(Swimlane::factory()->for($this->board))->create()->pluck('number')->push($this->card->number);

        $this->assertSame(31, $numbers->unique()->count());
        $numbers->each(fn (int $number) => $this->assertTrue($number >= Card::NUMBER_MIN && $number <= Card::NUMBER_MAX));
    }

    public function test_card_addresses_use_the_card_number(): void
    {
        $this->assertSame(
            url("/acme/boards/{$this->board->id}/cards/{$this->card->number}"),
            route('client.boards.cards.show', [$this->client, $this->board, $this->card]),
        );
        $this->assertSame(url("/acme/cards/{$this->card->number}/panel"), route('client.cards.panel', [$this->client, $this->card]));
    }

    public function test_a_member_opens_a_card_by_its_number_or_by_an_older_uuid_link(): void
    {
        foreach ([$this->card->number, $this->card->id] as $key) {
            $this->actingAs($this->member)->get("/acme/boards/{$this->board->id}/cards/{$key}")->assertOk()->assertSee('Write brief');
            $this->actingAs($this->member)->get("/acme/cards/{$key}/panel")->assertOk()->assertSee('Write brief');
        }
    }

    /**
     * @return array<string, array{string}>
     */
    public static function malformedKeys(): array
    {
        return [
            'seven digits' => ['1234567'],
            'nine digits' => ['123456789'],
            'letters' => ['abcdefgh'],
            'number with a sign' => ['-1234567'],
        ];
    }

    #[DataProvider('malformedKeys')]
    public function test_malformed_card_ids_get_404(string $key): void
    {
        $this->actingAs($this->member)->get("/acme/cards/{$key}/panel")->assertNotFound();
    }

    public function test_an_unknown_number_gets_404(): void
    {
        $unused = $this->card->number === Card::NUMBER_MAX ? Card::NUMBER_MIN : $this->card->number + 1;

        $this->actingAs($this->member)->get("/acme/cards/{$unused}/panel")->assertNotFound();
    }

    public function test_a_card_from_another_client_gets_404_by_number_and_by_uuid(): void
    {
        $elsewhere = Card::factory()->create(['title' => 'Secret plan']);

        foreach ([$elsewhere->number, $elsewhere->id] as $key) {
            $this->actingAs($this->member)->get("/acme/cards/{$key}/panel")->assertNotFound()->assertDontSee('Secret plan');
            $this->actingAs($this->member)->get("/acme/boards/{$this->board->id}/cards/{$key}")->assertNotFound();
        }
    }

    public function test_a_card_on_another_board_of_the_client_gets_404_under_the_wrong_board(): void
    {
        $other = Card::factory()->for(Swimlane::factory()->for(Board::factory()->for($this->client)))->create();

        $this->actingAs($this->member)->get("/acme/boards/{$this->board->id}/cards/{$other->number}")->assertNotFound();
    }

    public function test_someone_outside_the_client_gets_404(): void
    {
        $outsider = Membership::factory()->create()->user;

        $this->actingAs($outsider)->get("/acme/cards/{$this->card->number}/panel")->assertNotFound();
        $this->actingAs($outsider)->get("/acme/boards/{$this->board->id}/cards/{$this->card->number}")->assertNotFound();
    }

    public function test_the_drawer_header_shows_the_card_id_and_archive_only_for_board_administrators(): void
    {
        $header = fn (User $user) => HTMLDocument::createFromString(
            '<!doctype html><body>'.$this->actingAs($user)->get(route('client.cards.panel', [$this->client, $this->card]))->getContent(),
            LIBXML_NOERROR,
        )->querySelector('[data-card-panel] > div');

        $memberHeader = $header($this->member);
        $this->assertSame((string) $this->card->number, $memberHeader->querySelector('[data-copy-card-number]')->getAttribute('data-copy-card-number'));
        $this->assertStringNotContainsString('Archive card', $memberHeader->textContent);

        $boardAdmin = Membership::factory()->for($this->client)->onBoards($this->board)->create()->user;
        $this->board->admins()->attach($boardAdmin, ['client_id' => $this->client->id]);
        $adminHeader = $header($boardAdmin);
        $this->assertStringContainsString('Archive card', $adminHeader->textContent);
        $this->assertNotNull($adminHeader->querySelector('form[action="'.route('client.boards.cards.archive', [$this->client, $this->board, $this->card]).'"]'));
    }
}
