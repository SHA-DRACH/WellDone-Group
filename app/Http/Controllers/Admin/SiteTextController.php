<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Support\Permissions;
use App\Support\Settings;
use App\Support\SiteText;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** The wording of the public website: headings, introductions, buttons, menus. */
class SiteTextController extends Controller
{
    public function edit(Request $request, ?string $page = null): View
    {
        abort_unless($request->user()->can(Permissions::SITE_TEXT_UPDATE), 403);

        $pages = SiteText::pages();
        $page = $page ?? (string) array_key_first($pages);
        abort_unless(isset($pages[$page]), 404);

        return view('admin.site-text', ['pages' => array_keys($pages), 'page' => $page, 'items' => $pages[$page]]);
    }

    public function update(Request $request, string $page, Settings $settings): RedirectResponse
    {
        abort_unless($request->user()->can(Permissions::SITE_TEXT_UPDATE), 403);

        $items = SiteText::pages()[$page] ?? abort(404);
        $data = $request->validate(['text' => ['required', 'array'], 'text.*' => ['nullable', 'string', 'max:3000']])['text'];
        $changed = 0;

        foreach ($items as $key => $default) {
            $field = md5($key);

            if (! array_key_exists($field, $data)) {
                continue;
            }

            $value = trim(str_replace("\r\n", "\n", (string) $data[$field]));
            $row = Setting::query()->where('group', 'text')->where('key', $key)->first();

            // Blank, or the same as shipped: back to the original wording.
            if ($value === '' || $value === $default) {
                $changed += $row?->delete() ? 1 : 0;
            } elseif ($row?->value !== $value) {
                Setting::query()->updateOrCreate(['group' => 'text', 'key' => $key], [
                    'value' => $value, 'type' => 'text', 'label' => $key, 'is_public' => true,
                ]);
                $changed++;
            }
        }

        $settings->flush();

        if ($changed) {
            activity('site-text')->causedBy($request->user())->event('updated')->log("Changed {$changed} piece(s) of text on: {$page}");
        }

        return redirect()->route('admin.site-text.edit', $page)->with('success', $changed ? "{$changed} change(s) saved." : 'Nothing changed.');
    }
}
