@extends('layouts.app')

@section('judul', 'Chatbot')

@section('konten')
    @include('partials.pesan-global')

    <div class="kontainer-patokan">
        {{-- Tab judul laman menempel di panel chatbot (target di _panel saat selaluTerbuka). --}}
        @include('chatbot._panel', ['selaluTerbuka' => true])
    </div>
@endsection
