<?php

namespace App\Http\Controllers;

use App\Models\DisorderClass;
use Illuminate\Http\Request;

class DisorderClassController extends Controller
{
    public function index()
    {
        return view('disorders.index', ['classes' => DisorderClass::withCount('datasetImages')->get()]);
    }

    public function edit(DisorderClass $disorder)
    {
        return view('disorders.edit', compact('disorder'));
    }

    public function update(Request $request, DisorderClass $disorder)
    {
        $disorder->update($request->validate(['description' => 'nullable|string|max:10000', 'scientific_name' => 'nullable|string|max:150', 'risk_level' => 'nullable|string|max:30', 'initial_treatment' => 'nullable|string|max:10000']));

        return redirect()->route('disorders.index')->with('status', 'Informasi disimpan.');
    }
}
