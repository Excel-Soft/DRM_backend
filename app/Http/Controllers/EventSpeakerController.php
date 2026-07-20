<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\EventSpeaker;

class EventSpeakerController extends Controller
{
    public function store(Request $request)
    {
        $speaker = EventSpeaker::create($request->all());
        return response()->json(['status' => true, 'message' => 'Speaker added successfully', 'speaker' => $speaker]);
    }
}
