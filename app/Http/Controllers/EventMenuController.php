<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\EventMenu;

class EventMenuController extends Controller
{
    public function index()
    {
        $menus = EventMenu::with('event')->orderBy('id', 'desc')->get();
        return response()->json(['status' => true, 'menus' => $menus]);
    }

    public function store(Request $request)
    {
        $menu = EventMenu::create($request->all());
        return response()->json(['status' => true, 'message' => 'Event menu created successfully', 'menu' => $menu]);
    }
}
