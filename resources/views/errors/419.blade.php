{{--
    iTOUR — Davao Oriental Tourism Information System

    Purpose: Error page for an expired form or session (HTTP 419).
    Programmer/s: iTOUR Development Team
    Copyright (c) 2026 iTOUR Development Team. All rights reserved.
--}}
@extends('errors.layout', ['blnShowAccountLinks' => true, 'blnOfferSignIn' => true])

@section('title', 'Page expired')
@section('code', '419')
@section('message', 'This page was open for too long, or your session ended, so nothing was saved. Go back, refresh the page, and try again. If you were signed out, please sign in again.')
