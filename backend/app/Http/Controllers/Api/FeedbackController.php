<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Feedback;
use Illuminate\Http\Request;

class FeedbackController extends Controller
{
    public function store(Request $request)
    {
        $data = $request->validate([
            'category' => ['required', 'in:bug,content,idea,other'],
            'message' => ['required', 'string', 'max:1000'],
        ]);

        $message = trim(strip_tags($data['message']));
        abort_if($message === '', 422, 'Message cannot be empty.');

        Feedback::create([
            'user_id' => $request->user()->id,
            'category' => $data['category'],
            'message' => $message,
        ]);

        return response()->json(['ok' => true], 201);
    }
}
