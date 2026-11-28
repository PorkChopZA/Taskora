<?php

namespace App\Http\Controllers\Client;

use App\Http\Controllers\Controller;
use App\Http\Requests\Client\ChecklistTemplateRequest;
use App\Models\ChecklistTemplate;
use App\Models\Client;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * A client's checklist templates (ADR-19), shared by all its boards. Client administrators and platform
 * administrators only (the route's manage-checklist-templates gate).
 */
class ChecklistTemplateController extends Controller
{
    public function index(Client $client): View
    {
        return view('client.checklist-templates.index', [
            'client' => $client,
            'templates' => $client->checklistTemplates()->withCount('items')->get(),
        ]);
    }

    public function store(ChecklistTemplateRequest $request, Client $client): RedirectResponse
    {
        $template = DB::transaction(function () use ($request, $client): ChecklistTemplate {
            $template = (new ChecklistTemplate(['name' => $request->validated('name')]))->forceFill([
                'client_id' => $client->getKey(),
                'created_by' => $request->user()->getKey(),
            ]);
            $template->save();
            $template->replaceItems($request->itemLines());

            return $template;
        });

        return redirect()
            ->route('client.checklist-templates.index')
            ->with('status', "Created the template {$template->name}.");
    }

    public function edit(Client $client, ChecklistTemplate $checklistTemplate): View
    {
        return view('client.checklist-templates.edit', [
            'client' => $client,
            'template' => $checklistTemplate,
            'items' => $checklistTemplate->items()->pluck('body')->join("\n"),
        ]);
    }

    public function update(ChecklistTemplateRequest $request, Client $client, ChecklistTemplate $checklistTemplate): RedirectResponse
    {
        DB::transaction(function () use ($request, $checklistTemplate): void {
            $checklistTemplate->update(['name' => $request->validated('name')]);
            $checklistTemplate->replaceItems($request->itemLines());
        });

        return redirect()
            ->route('client.checklist-templates.index')
            ->with('status', "Saved the template {$checklistTemplate->name}.");
    }

    public function destroy(Client $client, ChecklistTemplate $checklistTemplate): RedirectResponse
    {
        $checklistTemplate->delete();

        return redirect()
            ->route('client.checklist-templates.index')
            ->with('status', "Deleted the template {$checklistTemplate->name}. Cards that used it keep their checklists.");
    }
}
