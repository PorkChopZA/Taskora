<?php

namespace Tests\Feature\Client;

use App\Models\ChecklistTemplate;
use App\Models\Client;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Managing a client's checklist templates (ADR-19): client and platform administrators only.
 */
class ChecklistTemplateControllerTest extends TestCase
{
    use RefreshDatabase;

    private Client $client;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->client = Client::factory()->onPlan('team')->create(['name' => 'Acme Design']);
        $this->admin = Membership::factory()->for($this->client)->admin()->create()->user;
    }

    /**
     * @return list<string>
     */
    private function itemsOf(ChecklistTemplate $template): array
    {
        return $template->items()->pluck('body')->all();
    }

    public function test_a_client_administrator_creates_a_template_from_lines(): void
    {
        $this->actingAs($this->admin)
            ->post(route('client.checklist-templates.store', $this->client), [
                'name' => '  New   starter ',
                'items' => "Create accounts\r\n\r\n   Order a  laptop  \nBook induction\n",
            ])
            ->assertRedirect(route('client.checklist-templates.index', $this->client))
            ->assertSessionHas('status', 'Created the template New starter.');

        $template = ChecklistTemplate::sole();
        $this->assertSame('New starter', $template->name);
        $this->assertSame($this->client->id, $template->client_id);
        $this->assertTrue($template->creator->is($this->admin));
        $this->assertSame(['Create accounts', 'Order a laptop', 'Book induction'], $this->itemsOf($template));
        $this->assertSame([1024, 2048, 3072], $template->items()->pluck('position')->all());
        $this->assertSame([$this->client->id], $template->items()->pluck('client_id')->unique()->all());
    }

    public function test_the_list_shows_templates_by_name_with_their_item_counts(): void
    {
        ChecklistTemplate::factory()->for($this->client)->withItems(['A', 'B'])->create(['name' => 'Release']);
        ChecklistTemplate::factory()->for($this->client)->withItems(['A'])->create(['name' => 'Onboarding']);
        ChecklistTemplate::factory()->withItems(['A'])->create(['name' => 'Another client']);

        $this->actingAs($this->admin)->get(route('client.checklist-templates.index', $this->client))
            ->assertOk()
            ->assertSeeInOrder(['Onboarding', '1 item', 'Release', '2 items'])
            ->assertDontSee('Another client');
    }

    public function test_names_are_required_unique_regardless_of_capitals_and_at_most_80_characters(): void
    {
        ChecklistTemplate::factory()->for($this->client)->withItems(['A'])->create(['name' => 'Onboarding']);
        ChecklistTemplate::factory()->withItems(['A'])->create(['name' => 'Release']);

        $post = fn (string $name) => $this->actingAs($this->admin)
            ->post(route('client.checklist-templates.store', $this->client), ['name' => $name, 'items' => 'One']);

        $post('ONBOARDING')->assertSessionHasErrors(['name' => 'There is already a template with this name.']);
        $post(' ')->assertSessionHasErrors('name');
        $post(str_repeat('a', 81))->assertSessionHasErrors('name');
        $post('Release')->assertSessionHasNoErrors();

        $this->assertSame(2, ChecklistTemplate::query()->where('client_id', $this->client->id)->count());
    }

    public function test_items_need_one_to_fifty_lines_of_at_most_300_characters(): void
    {
        $post = fn (string $items) => $this->actingAs($this->admin)
            ->post(route('client.checklist-templates.store', $this->client), ['name' => 'Template', 'items' => $items]);

        $post("\n  \n")->assertSessionHasErrors(['item_lines' => 'Add at least one item, one per line.']);
        $post(implode("\n", range(1, 51)))->assertSessionHasErrors(['item_lines' => 'A template can have at most 50 items.']);
        $post("Fine\n".str_repeat('a', 301))->assertSessionHasErrors(['item_lines.1' => 'Each item can be at most 300 characters. Line 2 is longer.']);

        $this->assertSame(0, ChecklistTemplate::count());

        $post(implode("\n", range(1, 50)))->assertSessionHasNoErrors();
    }

    public function test_an_administrator_edits_a_template_and_keeps_its_name_without_a_clash(): void
    {
        $template = ChecklistTemplate::factory()->for($this->client)->withItems(['Old one', 'Old two'])->create(['name' => 'Release']);

        $this->actingAs($this->admin)->get(route('client.checklist-templates.edit', [$this->client, $template]))
            ->assertOk()
            ->assertSee("Old one\nOld two");

        $this->actingAs($this->admin)
            ->put(route('client.checklist-templates.update', [$this->client, $template]), ['name' => 'release', 'items' => "Tag\nDeploy"])
            ->assertRedirect(route('client.checklist-templates.index', $this->client))
            ->assertSessionHas('status', 'Saved the template release.');

        $this->assertSame(['Tag', 'Deploy'], $this->itemsOf($template->fresh()));
    }

    public function test_an_administrator_deletes_a_template(): void
    {
        $template = ChecklistTemplate::factory()->for($this->client)->withItems(['A'])->create(['name' => 'Release']);

        $this->actingAs($this->admin)
            ->delete(route('client.checklist-templates.destroy', [$this->client, $template]))
            ->assertSessionHas('status', 'Deleted the template Release. Cards that used it keep their checklists.');

        $this->assertSame(0, ChecklistTemplate::count());
        $this->assertDatabaseCount('checklist_template_items', 0);
    }

    public function test_members_cannot_manage_templates_or_see_the_link(): void
    {
        $member = Membership::factory()->for($this->client)->create()->user;
        $template = ChecklistTemplate::factory()->for($this->client)->withItems(['A'])->create();

        $this->actingAs($member)->get(route('client.checklist-templates.index', $this->client))->assertForbidden();
        $this->actingAs($member)->post(route('client.checklist-templates.store', $this->client), ['name' => 'X', 'items' => 'A'])->assertForbidden();
        $this->actingAs($member)->put(route('client.checklist-templates.update', [$this->client, $template]), ['name' => 'X', 'items' => 'A'])->assertForbidden();
        $this->actingAs($member)->delete(route('client.checklist-templates.destroy', [$this->client, $template]))->assertForbidden();
        $this->actingAs($member)->get(route('client.home', $this->client))->assertDontSee('Checklist templates');

        $this->actingAs($this->admin)->get(route('client.home', $this->client))
            ->assertSee('href="'.route('client.checklist-templates.index', $this->client).'"', false);
    }

    public function test_a_platform_administrator_can_manage_templates(): void
    {
        $this->actingAs(User::factory()->platformAdmin()->create())
            ->post(route('client.checklist-templates.store', $this->client), ['name' => 'Release', 'items' => 'Tag'])
            ->assertSessionHasNoErrors();

        $this->assertSame(1, ChecklistTemplate::count());
    }

    public function test_another_clients_template_gets_404(): void
    {
        $elsewhere = ChecklistTemplate::factory()->withItems(['A'])->create(['name' => 'Secret']);

        $this->actingAs($this->admin)->get(route('client.checklist-templates.edit', [$this->client, $elsewhere]))->assertNotFound();
        $this->actingAs($this->admin)->delete(route('client.checklist-templates.destroy', [$this->client, $elsewhere]))->assertNotFound();

        $this->assertSame(1, ChecklistTemplate::count());
    }
}
