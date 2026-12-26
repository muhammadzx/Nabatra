<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ContactController extends Controller
{
    public function store(Request $request)
    {
        $message = $request->validate([
            'name' => 'required|string|max:120',
            'email' => 'required|email|max:255',
            'subject' => 'required|string|max:180',
            'message' => 'required|string|max:4000',
        ]);

        DB::table('contact_messages')->insert($message + [
            'user_id' => $request->user()?->id,
            'created_at' => now(),
        ]);

        return redirect()->route('contact')->with('contact_sent', true);
    }
}
