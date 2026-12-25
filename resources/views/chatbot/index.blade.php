@extends('layouts.app')

@section('judul', 'Chatbot')

@section('konten')
    <div class="judul-halaman">
        <h2>Chatbot</h2>
    </div>

    @include('partials.pesan-global')

    <div class="kontainer-patokan">
        @include('chatbot._panel', ['selaluTerbuka' => true])
    </div>
@endsection
