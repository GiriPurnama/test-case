<?php

namespace App\Http\Controllers;

use App\Models\Tag;
use App\Models\TestCase;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class TestCaseTagController extends Controller
{
    public function store(Request $request, TestCase $testCase): RedirectResponse
    {
        $this->authorize('update', $testCase);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:50'],
            'color' => ['nullable', 'string', 'max:20'],
        ]);

        $tag = Tag::firstOrCreate(
            ['name' => trim($data['name'])],
            ['color' => $data['color'] ?? null]
        );

        $testCase->tags()->syncWithoutDetaching([$tag->id]);

        return back()->with('status', 'Tag "'.$tag->name.'" berhasil ditambahkan.');
    }

    public function destroy(TestCase $testCase, Tag $tag): RedirectResponse
    {
        $this->authorize('update', $testCase);

        $testCase->tags()->detach($tag->id);

        return back()->with('status', 'Tag "'.$tag->name.'" berhasil dilepas.');
    }
}
