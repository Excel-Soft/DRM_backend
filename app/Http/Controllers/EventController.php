<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Event;

class EventController extends Controller
{
    public function index()
    {
        $events = Event::with('speakers')->orderBy('id', 'desc')->get();
        return response()->json(['status' => true, 'events' => $events]);
    }

    public function store(Request $request)
    {
        $event = Event::create($request->all());
        return response()->json(['status' => true, 'message' => 'Event created successfully', 'event' => $event]);
    }
}
