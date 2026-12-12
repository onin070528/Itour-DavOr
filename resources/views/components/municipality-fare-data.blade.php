{{-- Data for the municipality fare hover on Mapbox maps (resources/js/municipality_fares.js). --}}
@php
    $arrFareData = [
        'fares' => config('municipality_fares.municipalities'),
        'checkedOn' => config('municipality_fares.checked_on'),
        'boundariesUrl' => asset('data/davao_oriental_municipalities.geojson'),
        'exploreUrl' => route('explore'),
    ];
@endphp
<script type="application/json" id="municipality-fare-data">@json($arrFareData)</script>
