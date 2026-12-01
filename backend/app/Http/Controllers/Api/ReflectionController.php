<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Attempt;
use App\Models\Reflection;
use Illuminate\Http\Request;

class ReflectionController extends Controller
{
    public function store(Request $request, Attempt $attempt)
    {
        abort_unless($attempt->user_id === $request->user()->id, 403);

        $body = $this->cleanBody($request);

        $reflection = Reflection::updateOrCreate(
            ['attempt_id' => $attempt->id],
            ['user_id' => $request->user()->id, 'body' => $body]
        );

        return response()->json($reflection, 201);
    }

    public function update(Request $request, Reflection $reflection)
    {
        abort_unless($reflection->user_id === $request->user()->id, 403);

        $reflection->update(['body' => $this->cleanBody($request)]);

        return $reflection;
    }

    public function destroy(Request $request, Reflection $reflection)
    {
        abort_unless($reflection->user_id === $request->user()->id, 403);

        $reflection->delete();

        return response()->noContent();
    }

    private function cleanBody(Request $request): string
    {
        $request->validate(['body' => ['required', 'string', 'max:500']]);

        // Strip HTML so reflections can never carry markup.
        $body = trim(strip_tags($request->input('body')));
        abort_if($body === '', 422, 'Reflection cannot be empty.');

        return $body;
    }
}
