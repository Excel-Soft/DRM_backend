<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\EventDuty;

class EventDutyController extends Controller
{
    public function index()
    {
        $duties = EventDuty::with('event')->orderBy('id', 'desc')->get();
        return response()->json(['status' => true, 'duties' => $duties]);
    }

    public function store(Request $request)
    {
        $duty = EventDuty::create($request->all());
        return response()->json(['status' => true, 'message' => 'Event duty assigned successfully', 'duty' => $duty]);
    }
}
