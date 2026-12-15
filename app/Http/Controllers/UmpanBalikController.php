<?php

namespace App\Http\Controllers;

use App\Models\UmpanBalikHalaman;
use Illuminate\Http\Request;

class UmpanBalikController extends Controller
{
    public function simpan(Request $request)
    {
        $data = $request->validate([
            'suara' => ['required', 'in:suka,tidak_suka'],
            'halaman' => ['required', 'string', 'max:255'],
        ]);

        $halaman = '/'.ltrim($data['halaman'], '/');

        UmpanBalikHalaman::create([
            'halaman' => $halaman,
            'suara' => $data['suara'],
        ]);

        session()->put('umpan_balik_sudah', array_merge(
            (array) session('umpan_balik_sudah', []),
            [$halaman]
        ));

        return back()->with('umpan_balik_terkirim', $halaman);
    }
}
