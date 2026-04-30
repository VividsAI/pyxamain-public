@php
    $team = Auth::user()->getAttribute('team');
    $teamManager = Auth::user()->getAttribute('teamManager');
@endphp
@extends('panel.layout.app', ['disable_tblr' => true])
@section('title', __('Social Media'))
@section('titlebar_actions', '')

@section('content')
<div class="py-20 flex justify-center">
    <div class="w-full max-w-3xl">

        {{-- Coming Soon Section --}}
        <div class="rounded-3xl border border-yellow-300 bg-yellow-50 p-10 shadow-sm text-center">

            <div class="text-5xl mb-4">🚧</div>

            <h1 class="text-3xl font-bold text-yellow-700 mb-3">
                {{ __('Social Media Suite — Coming Soon!') }}
            </h1>

            <p class="text-yellow-700 text-base leading-relaxed max-w-xl mx-auto">
                {{ __('We are working to bring you powerful social media posting, scheduling, and automation tools directly inside your dashboard.') }}
            </p>

            <p class="text-yellow-600 text-sm mt-4">
                {{ __('Stay tuned — launching very soon!') }}
            </p>

        </div>

    </div>
</div>
@endsection