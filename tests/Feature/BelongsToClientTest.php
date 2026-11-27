<?php

namespace Tests\Feature;

use App\Models\Board;
use App\Models\Client;
use App\Models\Membership;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The BelongsToClient safety net (ADR-5), exercised through Board.
 */
class BelongsToClientTest extends TestCase
{
    use RefreshDatabase;

    public function test_queries_see_only_the_current_clients_rows(): void
    {
        $acme = Client::factory()->create();
        $other = Client::factory()->create();
        $acmeBoard = Board::factory()->for($acme)->create();
        Board::factory()->for($other)->create();

        app()->instance(Client::CURRENT, $acme);

        $this->assertSame([$acmeBoard->id], Board::query()->pluck('id')->all());
        $this->assertNull(Board::query()->whereBelongsTo($other)->first());
    }

    public function test_queries_see_every_row_outside_a_client_page(): void
    {
        Board::factory()->count(2)->create();

        $this->assertNull(Client::current());
        $this->assertSame(2, Board::count());
    }

    public function test_new_rows_get_the_current_clients_id(): void
    {
        $acme = Client::factory()->create();
        app()->instance(Client::CURRENT, $acme);

        $board = new Board(['name' => 'Website']);
        $board->save();

        $this->assertSame($acme->id, $board->client_id);
    }

    public function test_an_explicit_client_id_is_kept(): void
    {
        $acme = Client::factory()->create();
        $other = Client::factory()->create();
        app()->instance(Client::CURRENT, $acme);

        $board = (new Board(['name' => 'Website']))->forceFill(['client_id' => $other->id]);
        $board->save();

        $this->assertSame($other->id, $board->client_id);
    }

    public function test_the_current_client_is_cleared_after_each_client_request(): void
    {
        $membership = Membership::factory()->create();

        $this->actingAs($membership->user)->get(route('client.home', $membership->client))->assertOk();

        $this->assertNull(Client::current());
    }
}
