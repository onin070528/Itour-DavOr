{{--
    iTOUR — Davao Oriental Tourism Information System

    Purpose: Error page for a request larger than PHP's post_max_size (HTTP 413).
    PHP discards such a request before Laravel runs, so the typed form values
    cannot be returned; the browser's Back button usually still has them.
    The photo forms check sizes in the browser first, so this is rare.
    Programmer/s: iTOUR Development Team
    Copyright (c) 2026 iTOUR Development Team. All rights reserved.
--}}
@extends('errors::minimal')

@section('title', 'Upload Too Large')
@section('code', '413')
@section('message', 'The photos are too large to send together. Go back, choose fewer or smaller photos, and try again.')
