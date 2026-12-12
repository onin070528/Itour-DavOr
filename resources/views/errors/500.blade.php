{{--
    iTOUR — Davao Oriental Tourism Information System

    Purpose: Error page for an unexpected server error (HTTP 500). Never shows
    the error itself; the details go to the application log only.
    Programmer/s: iTOUR Development Team
    Copyright (c) 2026 iTOUR Development Team. All rights reserved.
--}}
@extends('errors.layout', ['blnShowAccountLinks' => true])

@section('title', 'Something went wrong')
@section('code', '500')
@section('message', 'An unexpected problem happened on our side, and your request could not be completed. Please try again in a moment. If it keeps happening, please contact the iTOUR administrator.')
