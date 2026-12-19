<?php

namespace Pterodactyl\Http\Controllers\Admin;

use Illuminate\View\View;
use Illuminate\Support\Str;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\RedirectResponse;
use Prologue\Alerts\AlertsMessageBag;
use Pterodactyl\Http\Controllers\Controller;

class AnnouncementController extends Controller
{
    public function __construct(private AlertsMessageBag $alert)
    {
    }

    public function index(): View
    {
        return view('admin.announcements.index', [
            'announcements' => DB::table('nodexa_announcements')->orderByDesc('pinned')->orderByDesc('published_at')->orderByDesc('id')->get(),
        ]);
    }

    public function create(): View
    {
        return view('admin.announcements.form', ['announcement' => null]);
    }

    public function edit(int $announcement): View
    {
        $row = DB::table('nodexa_announcements')->where('id', $announcement)->first();
        abort_unless($row, 404);

        return view('admin.announcements.form', ['announcement' => $row]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $base = Str::slug($data['title']) ?: 'meddelelse';
        $slug = $base;
        for ($i = 2; DB::table('nodexa_announcements')->where('slug', $slug)->exists(); $i++) {
            $slug = $base . '-' . $i;
        }
        $id = DB::table('nodexa_announcements')->insertGetId($data + [
            'slug' => $slug,
            'author_id' => $request->user()->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->alert->success($data['published'] ? 'Meddelelsen er udgivet.' : 'Meddelelsen er gemt som kladde.')->flash();

        return redirect()->route('admin.announcements.edit', $id);
    }

    public function update(Request $request, int $announcement): RedirectResponse
    {
        $row = DB::table('nodexa_announcements')->where('id', $announcement)->first();
        abort_unless($row, 404);
        $data = $this->validated($request, $row);
        DB::table('nodexa_announcements')->where('id', $announcement)->update($data + ['updated_at' => now()]);
        $this->alert->success('Meddelelsen er gemt.')->flash();

        return redirect()->route('admin.announcements.edit', $announcement);
    }

    public function destroy(int $announcement): RedirectResponse
    {
        DB::table('nodexa_announcements')->where('id', $announcement)->delete();
        $this->alert->success('Meddelelsen er slettet.')->flash();

        return redirect()->route('admin.announcements');
    }

    private function validated(Request $request, ?object $row = null): array
    {
        $data = $request->validate([
            'title' => 'required|string|max:160',
            'excerpt' => 'nullable|string|max:300',
            'body' => 'required|string|max:50000',
            'published' => 'nullable|boolean',
            'pinned' => 'nullable|boolean',
            'published_at' => 'nullable|date',
        ]);
        $published = (bool) ($data['published'] ?? false);
        $publishedAt = !empty($data['published_at'])
            ? \Carbon\Carbon::parse($data['published_at'])
            : ($row?->published_at ? \Carbon\Carbon::parse($row->published_at) : ($published ? now() : null));

        return [
            'title' => $data['title'],
            'excerpt' => $data['excerpt'] ?? null,
            'body' => $data['body'],
            'published' => $published,
            'pinned' => (bool) ($data['pinned'] ?? false),
            'published_at' => $publishedAt,
        ];
    }
}
