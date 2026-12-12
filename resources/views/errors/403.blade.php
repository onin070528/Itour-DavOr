{{--
    iTOUR — Davao Oriental Tourism Information System

    Purpose: Error page for a refused request (HTTP 403).
    Programmer/s: iTOUR Development Team
    Copyright (c) 2026 iTOUR Development Team. All rights reserved.
--}}
@extends('errors.layout', ['blnShowAccountLinks' => true])

@section('title', 'Access denied')
@section('code', '403')
@section('message', 'You do not have permission to open this page or to do this action. If you think this is a mistake, please contact your administrator.')
