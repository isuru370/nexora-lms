<?php

namespace App\Http\Controllers\Manage;

use App\Http\Controllers\Controller;
use App\Models\Teacher;
use App\Services\Nexora\NexoraClient;
use App\Services\Nexora\NexoraTeachers;
use App\Support\AuditLogger;
use App\Tenancy\CurrentTeacher;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use RuntimeException;

/**
 * Owner of an institute: link to its Nexora (physical classes) system and
 * bring Nexora teachers online. Nexora itself does not change.
 */
class NexoraController extends Controller
{
    public function __construct(private CurrentTeacher $current) {}

    /**
     * Settings → Teachers: save the Nexora link and key (the key is kept
     * encrypted; empty keeps the saved one).
     */
    public function save(Request $request): RedirectResponse
    {
        $site = $this->institute();
        $data = $request->validate([
            'nexora_url' => ['required', 'url:http,https', 'max:200'],
            'nexora_key' => [$site->nexora_key ? 'nullable' : 'required', 'string', 'min:16', 'max:200'],
        ], ['nexora_key.min' => __('The key is too short. Use the long one from Nexora\'s NEXORA_LMS_KEY.')]);

        $site->forceFill(['nexora_url' => rtrim($data['nexora_url'], '/')] + (filled($data['nexora_key'] ?? null) ? ['nexora_key' => trim($data['nexora_key'])] : []))->save();
        AuditLogger::log('nexora.connected', $site, ['url' => $site->nexora_url]);

        return redirect()->to(route('manage.settings.teachers').'#nexora')->with('status', __('Saved. Press "Test" to check it.'));
    }

    public function test(NexoraClient $client): RedirectResponse
    {
        try {
            $n = count($client->teachers($this->institute()));
        } catch (RuntimeException $e) {
            return redirect()->to(route('manage.settings.teachers').'#nexora')->withErrors(['nexora' => $e->getMessage()]);
        }

        return redirect()->to(route('manage.settings.teachers').'#nexora')->with('status', __('Connected. Nexora has :n teachers.', ['n' => $n]));
    }

    public function disconnect(): RedirectResponse
    {
        $site = $this->institute();
        $site->forceFill(['nexora_url' => null, 'nexora_key' => null])->save();
        AuditLogger::log('nexora.disconnected', $site);

        return redirect()->to(route('manage.settings.teachers').'#nexora')->with('status', __('Disconnected. Teachers brought in stay as they are.'));
    }

    /**
     * Teachers & staff → Import from Nexora.
     */
    public function index(NexoraTeachers $teachers): View|RedirectResponse
    {
        $site = $this->institute();
        if (! $site->nexora_url || ! $site->nexora_key) {
            return redirect()->to(route('manage.settings.teachers').'#nexora')->withErrors(['nexora' => __('Connect Nexora first.')]);
        }

        try {
            $rows = $teachers->rows($site);
        } catch (RuntimeException $e) {
            return view('manage.staff.nexora', ['rows' => collect(), 'error' => $e->getMessage()]);
        }

        return view('manage.staff.nexora', ['rows' => $rows, 'error' => null]);
    }

    public function import(Request $request, NexoraTeachers $teachers): RedirectResponse
    {
        $data = $request->validate([
            'teachers' => ['required', 'array', 'min:1', 'max:200'],
            'teachers.*' => ['integer'],
            'emails' => ['nullable', 'array'],
            'emails.*' => ['nullable', 'string', 'max:150'],
        ], ['teachers.required' => __('Tick the teachers to bring online.')]);

        try {
            $out = $teachers->import($this->institute(), array_map('intval', $data['teachers']), $data['emails'] ?? []);
        } catch (RuntimeException $e) {
            return back()->withErrors(['nexora' => $e->getMessage()]);
        }

        return redirect()->route('manage.staff.index')
            ->with('status', trim(__(':added added, :linked linked.', ['added' => count($out['added']), 'linked' => count($out['linked'])])
                .($out['skipped'] ? ' '.__('Not brought in: :list', ['list' => implode('; ', $out['skipped'])]) : '')))
            ->with('invite_links', array_values(array_filter($out['added'], fn ($a) => ! $a['emailed'])));
    }

    public function update(NexoraTeachers $teachers): RedirectResponse
    {
        try {
            $out = $teachers->update($this->institute());
        } catch (RuntimeException $e) {
            return back()->withErrors(['nexora' => $e->getMessage()]);
        }

        return redirect()->route('manage.staff.index')->with('status', trim(__(':n teachers updated from Nexora.', ['n' => $out['updated']])
            .($out['missing'] ? ' '.__('No longer in Nexora: :list', ['list' => implode(', ', $out['missing'])]) : '')));
    }

    private function institute(): Teacher
    {
        $site = $this->current->require();
        abort_unless($site->isInstitute(), 404);

        return $site;
    }
}
