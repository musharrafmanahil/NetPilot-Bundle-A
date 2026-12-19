<?php

namespace App\Http\Controllers;

use App\Activity;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class SettingsController
{
    public function show(Request $request)
    {
        $fields = ['workspace_name', 'notice'];
        if ($request->user()->can('administer')) {
            $fields = array_merge($fields, ['report_days', 'activity_page_size', 'revision', 'updated_at', 'updated_by']);
        }

        return response()->json(DB::table('system_settings')->find(1, $fields))->header('Cache-Control', 'no-store');
    }

    public function update(Request $request)
    {
        $safe = 'not_regex:/[<>\x00-\x1f\x7f]|(?:password|bearer|secret|token|api[-_ ]?key|authorization|private key)\b/i';
        $rules = [
            'workspace_name' => ['bail', 'required', 'string', 'max:60', $safe],
            'notice' => ['bail', 'present', 'nullable', 'string', 'max:240', $safe],
            'report_days' => 'required|integer:strict|between:1,92',
            'activity_page_size' => 'required|integer:strict|in:10,25,50',
            'revision' => 'required|integer:strict|min:0',
            'current_password' => 'required|string|max:72',
        ];
        abort_if(! $request->isJson() || $request->query->count() || array_diff_key($request->all(), $rules), 422, 'Unexpected settings.');
        $data = $request->validate($rules);
        $actor = $request->user();
        $proof = $data['current_password'];
        abort_unless(strlen($proof) <= 72 && ! str_contains($proof, "\0") && Hash::check($proof, $actor->password), 403, 'Administrator confirmation failed.');
        unset($data['current_password']);
        DB::transaction(function () use ($data, $actor) {
            $current = User::lockForUpdate()->find($actor->id);
            abort_unless($current?->can('administer') && $current->password === $actor->password, 403);
            $data['updated_by'] = $current->id;
            $data['updated_at'] = now('UTC');
            $revision = $data['revision']++;
            $changed = DB::table('system_settings')->where('id', 1)->where('revision', $revision)->update($data);
            abort_unless($changed === 1, 409, 'Settings changed. Reload before editing.');
            Activity::append($current->id, 'settings', 'update', 1, 200);
        });

        return $this->show($request);
    }
}
