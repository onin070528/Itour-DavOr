{{--
    iTOUR — Davao Oriental Tourism Information System

    Purpose: Error page for a request that could not be processed (HTTP 422).
    Programmer/s: iTOUR Development Team
    Copyright (c) 2026 iTOUR Development Team. All rights reserved.
--}}
@extends('errors.layout', ['blnShowAccountLinks' => true])

@section('title', 'Request could not be processed')
@section('code', '422')
@section('message', 'Some of the information could not be processed, so nothing was saved. Please go back, check what you entered, and try again.')
