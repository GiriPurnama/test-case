<?php

namespace App\Http\Controllers;

use App\Models\Tag;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class TagController extends Controller
{
    public function index(): View
    {
        return view('tags.index', [
            'tags' => Tag::query()->withCount(['testCases', 'findings'])->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:50', Rule::unique('tags', 'name')],
            'color' => ['nullable', 'string', 'max:20'],
        ]);

        $tag = Tag::create([
            'name' => trim($data['name']),
            'color' => $data['color'] ?? null,
        ]);

        return back()->with('status', 'Tag "'.$tag->name.'" berhasil dibuat.');
    }

    public function update(Request $request, Tag $tag): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:50', Rule::unique('tags', 'name')->ignore($tag->id)],
            'color' => ['nullable', 'string', 'max:20'],
        ]);

        $tag->update([
            'name' => trim($data['name']),
            'color' => $data['color'] ?? $tag->color,
        ]);

        return back()->with('status', 'Tag "'.$tag->name.'" berhasil diperbarui.');
    }

    public function merge(Request $request, Tag $tag): RedirectResponse
    {
        $data = $request->validate([
            'target_id' => ['required', 'integer', 'exists:tags,id', 'different:'.$tag->id],
        ]);

        $target = Tag::findOrFail($data['target_id']);

        $target->testCases()->syncWithoutDetaching($tag->testCases()->pluck('test_cases.id')->all());
        $target->findings()->syncWithoutDetaching($tag->findings()->pluck('uat_findings.id')->all());
        $tag->testCases()->detach();
        $tag->findings()->detach();

        $name = $tag->name;
        $tag->delete();

        return back()->with('status', 'Tag "'.$name.'" digabung ke "'.$target->name.'".');
    }

    public function destroy(Tag $tag): RedirectResponse
    {
        $name = $tag->name;
        $tag->testCases()->detach();
        $tag->findings()->detach();
        $tag->delete();

        return back()->with('status', 'Tag "'.$name.'" dihapus.');
    }
}
