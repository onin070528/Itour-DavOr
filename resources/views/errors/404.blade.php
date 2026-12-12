{{--
    iTOUR — Davao Oriental Tourism Information System

    Purpose: Error page for a page that does not exist (HTTP 404). An unknown
    URL has no session, so it offers only the public home page.
    Programmer/s: iTOUR Development Team
    Copyright (c) 2026 iTOUR Development Team. All rights reserved.
--}}
@extends('errors.layout', ['blnShowAccountLinks' => false])

@section('title', 'Page not found')
@section('code', '404')
@section('message', 'The page you are looking for does not exist or has been moved. Please check the address, or start again from the home page.')
