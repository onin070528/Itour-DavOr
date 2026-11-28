{{--
    iTOUR — Davao Oriental Tourism Information System

    Purpose: The figure cells of one Official Report row (establishment,
    subtotal, or grand total) — Male / Female / Total, the age groups, and
    Local / Foreign, plus a "Not specified" cell after each group when the
    report has any (App\Support\OfficialReportBuilder::unspecifiedCounts()).
    Programmer/s: iTOUR Development Team
    Copyright (c) 2026 iTOUR Development Team. All rights reserved.
--}}
@php
    $unspecified = \App\Support\OfficialReportBuilder::unspecifiedCounts($row);
@endphp

<td>{{ $row['male'] }}</td>
<td>{{ $row['female'] }}</td>
@if ($showUnspecified)
    <td>{{ $unspecified['sex'] }}</td>
@endif
<td>{{ $row['total'] }}</td>
<td>{{ $row['adults'] }}</td>
<td>{{ $row['children'] }}</td>
<td>{{ $row['seniors'] }}</td>
@if ($showUnspecified)
    <td>{{ $unspecified['age'] }}</td>
@endif
<td>{{ $row['local'] }}</td>
<td>{{ $row['foreign'] }}</td>
@if ($showUnspecified)
    <td>{{ $unspecified['residence'] }}</td>
@endif
