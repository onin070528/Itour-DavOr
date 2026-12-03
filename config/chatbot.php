<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Single configuration source for Ori, the tourism inquiry chatbot —
 * limits, the out-of-scope apology, and the predefined (local) knowledge base.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

return [

    /*
    |--------------------------------------------------------------------------
    | Limits
    |--------------------------------------------------------------------------
    */

    'max_message_length' => 300,
    'max_listing_results' => 5,
    'description_length' => 240,
    'requests_per_minute' => 30,

    /*
    |--------------------------------------------------------------------------
    | Out-of-scope reply
    |--------------------------------------------------------------------------
    |
    | Sent whenever a question matches nothing in the knowledge base or the
    | public directory. Ori never guesses and never answers from outside it.
    |
    */

    'apology' => "I'm sorry, I can only help with tourism information about Davao Oriental and how to use iTOUR — such as destinations, activities, recommendations, places to stay, food, wellness, farms, events, tour guides, feedback, and QR check-in. I'm sorry, but I can't help with that question. Feel free to ask me about those topics instead.",

    /*
    |--------------------------------------------------------------------------
    | Words ignored when looking for a listing name or municipality
    |--------------------------------------------------------------------------
    */

    'stop_words' => [
        'the', 'and', 'for', 'are', 'can', 'what', 'where', 'which', 'who', 'how', 'any', 'you', 'your', 'about',
        'tell', 'show', 'give', 'find', 'there', 'some', 'with', 'this', 'that', 'have', 'has', 'near', 'from',
    ],

    /*
    |--------------------------------------------------------------------------
    | Knowledge base
    |--------------------------------------------------------------------------
    |
    | One entry per topic. 'keywords' are whole words or phrases matched
    | (case-insensitive) against the visitor's message; the entry with the most
    | keyword matches answers. 'category' (a tbl_listings.lst_category value)
    | makes Ori also list matching published listings, narrowed to a municipality
    | when the question names one. 'link' is a named route shown as a button.
    | Answers must only state things this system actually does.
    |
    */

    'knowledge' => [

        [
            'id' => 'greeting',
            'keywords' => ['hi', 'hello', 'hey', 'good morning', 'good afternoon', 'good evening', 'kumusta', 'musta'],
            'answer' => "Hello! I'm Ori, your iTOUR tourism assistant. Ask me about destinations, places to stay, food, tour guides, or how to use iTOUR.",
        ],
        [
            'id' => 'thanks',
            'keywords' => ['thank you', 'thanks', 'salamat', 'maraming salamat'],
            'answer' => "You're welcome! Let me know if you need anything else about Davao Oriental tourism.",
        ],
        [
            'id' => 'about_itour',
            'keywords' => ['itour', 'what is itour', 'about this system', 'about this website', 'this system', 'this website', 'what can you do', 'who are you'],
            'answer' => 'iTOUR is the tourism information and monitoring system of Davao Oriental. You can browse destinations and tourism establishments, find places near you, send feedback, and check in at an establishment using its QR code. I am Ori, and I can answer questions about these topics.',
            'link' => ['route' => 'explore', 'label' => 'Explore Davao Oriental'],
        ],
        [
            'id' => 'davao_oriental',
            'keywords' => ['davao oriental', 'municipalities', 'towns', 'province'],
            'answer' => 'iTOUR covers tourism in the province of Davao Oriental. Use Explore to browse published destinations and establishments by municipality, category, or keyword.',
            'link' => ['route' => 'explore', 'label' => 'Browse the directory'],
        ],
        [
            // Activities: matched against published listings' names, types and descriptions.
            'id' => 'activities',
            'keywords' => ['activity', 'activities', 'things to do', 'what to do', 'thing to do', 'adventure', 'surf', 'surfing', 'diving', 'scuba', 'snorkeling', 'snorkel', 'swimming', 'hiking', 'trekking', 'trek', 'camping', 'kayak', 'kayaking', 'island hopping', 'zipline', 'fishing', 'bird watching', 'whale', 'dolphin', 'sunrise', 'rafting', 'canyoneering'],
            'answer' => 'Davao Oriental offers outdoor and nature activities such as beach and surf spots, waterfalls, mountain and nature-park visits, and guided tours. Here are published places in iTOUR related to that.',
            'search_terms' => ['surf', 'dive', 'diving', 'snorkel', 'swim', 'hike', 'trek', 'camp', 'kayak', 'island', 'zipline', 'fishing', 'bird', 'whale', 'dolphin', 'sunrise', 'adventure', 'beach', 'waterfall', 'mountain', 'nature'],
            'link' => ['route' => 'explore', 'label' => 'Explore activities and places'],
        ],
        [
            'id' => 'recreation',
            'keywords' => ['recreation', 'recreational', 'amusement'],
            'answer' => 'Here are some recreation and activity providers listed in iTOUR.',
            'category' => 'recreation-activities',
            'link' => ['route' => 'explore', 'label' => 'Browse recreation and activities'],
        ],
        [
            'id' => 'wellness',
            'keywords' => ['wellness', 'spa', 'massage', 'relax', 'relaxation', 'hilot'],
            'answer' => 'Here are some wellness and spa places listed in iTOUR.',
            'category' => 'wellness-spa',
            'link' => ['route' => 'explore', 'label' => 'Browse wellness and spa'],
        ],
        [
            'id' => 'farm_agri',
            'keywords' => ['farm', 'farms', 'agri', 'agri tourism', 'agritourism', 'plantation', 'farm visit', 'cacao', 'coconut'],
            'answer' => 'Here are some farm and agri-tourism places listed in iTOUR.',
            'category' => 'farm-agri-tourism',
            'link' => ['route' => 'explore', 'label' => 'Browse farm and agri-tourism'],
        ],
        [
            'id' => 'mice_events',
            'keywords' => ['mice', 'event', 'events', 'conference', 'meeting', 'function hall', 'wedding', 'seminar', 'venue'],
            'answer' => 'Here are some meeting, event and venue providers listed in iTOUR.',
            'category' => 'mice-events',
            'link' => ['route' => 'explore', 'label' => 'Browse MICE and events'],
        ],
        [
            'id' => 'destinations',
            'keywords' => ['destination', 'destinations', 'places to visit', 'places can i visit', 'visit', 'attraction', 'attractions', 'tourist spot', 'tourist spots', 'beach', 'beaches', 'waterfall', 'waterfalls', 'mountain', 'cave', 'museum', 'sightseeing', 'places'],
            'answer' => 'Here are some tourist destinations listed in iTOUR.',
            'category' => 'destinations',
            'link' => ['route' => 'explore', 'label' => 'See all destinations'],
        ],
        [
            'id' => 'accommodation',
            'keywords' => ['accommodation', 'accommodations', 'stay', 'hotel', 'hotels', 'resort', 'resorts', 'lodging', 'homestay', 'where can i sleep'],
            'answer' => 'Here are some places to stay listed in iTOUR.',
            'category' => 'accommodation',
            'link' => ['route' => 'explore', 'label' => 'Browse accommodations'],
        ],
        [
            'id' => 'food',
            'keywords' => ['food', 'eat', 'restaurant', 'restaurants', 'dining', 'cafe', 'coffee', 'meal', 'lunch', 'dinner', 'breakfast', 'kainan'],
            'answer' => 'Here are some places to eat listed in iTOUR.',
            'category' => 'restaurants',
            'link' => ['route' => 'explore', 'label' => 'Browse food and dining'],
        ],
        [
            'id' => 'transport',
            'keywords' => ['transport', 'transportation', 'van', 'tricycle', 'jeepney', 'shuttle', 'rent a car'],
            'answer' => 'Here are some transportation services listed in iTOUR.',
            'category' => 'transportation',
            'link' => ['route' => 'explore', 'label' => 'Browse transportation'],
        ],
        [
            'id' => 'tour_guides',
            'keywords' => ['tour guide', 'tour guides', 'guide', 'guides', 'guided tour'],
            'answer' => 'Here are some tour guides listed in iTOUR.',
            'category' => 'tour-guides',
            'link' => ['route' => 'explore', 'label' => 'Browse tour guides'],
        ],
        [
            'id' => 'delicacies',
            'keywords' => ['delicacy', 'delicacies', 'pasalubong', 'souvenir', 'souvenirs', 'local products', 'specialty', 'specialties'],
            'answer' => 'Here are some local delicacies and pasalubong places listed in iTOUR.',
            'category' => 'local-delicacies',
            'link' => ['route' => 'explore', 'label' => 'Browse local delicacies'],
        ],
        [
            // Listed after the category entries so a named category wins a tie ("recommend a hotel").
            'id' => 'recommendation',
            'keywords' => ['recommend', 'recommendation', 'recommendations', 'suggest a place', 'suggest places', 'best place', 'best places', 'best destination', 'popular place', 'popular places', 'popular destinations', 'top destinations', 'must visit', 'must see', 'must try', 'first time', 'where should i go', 'what should i visit', 'what to visit', 'plan my trip'],
            'answer' => 'Here are some published places I can recommend in Davao Oriental — destinations, a place to stay, somewhere to eat, and an activity.',
            'recommend' => true,
            'link' => ['route' => 'explore', 'label' => 'Explore more places'],
        ],
        [
            'id' => 'fees_hours',
            'keywords' => ['entrance fee', 'how much is the entrance', 'opening hours', 'operating hours', 'closing time', 'contact number'],
            'answer' => "Each listing page shows its entrance fee (for destinations), operating hours and contact details when the tourism office or establishment has provided them. Tell me the name of a place and I'll share what is listed, or open it from Explore.",
            'link' => ['route' => 'explore', 'label' => 'Open Explore'],
        ],
        [
            'id' => 'how_to_use',
            'keywords' => ['how to use', 'how do i use', 'how to search', 'filter', 'categories', 'guide me', 'user guide', 'tutorial'],
            'answer' => 'On Explore you can search by name or keyword, filter by municipality and category (destinations, accommodation, food and dining, farm and agri-tourism, wellness and spa, travel and tours, tourist transport, recreation and activities, MICE and events), and use Find Near Me. Open any listing to see its details, photos, map and feedback.',
            'link' => ['route' => 'explore', 'label' => 'Open Explore'],
        ],
        [
            'id' => 'tourism_office',
            'keywords' => ['tourism office', 'pto', 'provincial tourism office', 'lgu', 'municipal tourism', 'who manages', 'who runs', 'accreditation', 'accredited'],
            'answer' => 'iTOUR is run by the Provincial Tourism Office (PTO) of Davao Oriental together with each municipality\'s tourism office (LGU). Establishments and destinations are reviewed by them before they appear publicly, and each listing may show its accreditation status.',
        ],
        [
            'id' => 'near_me',
            'keywords' => ['near me', 'nearby', 'nearest', 'closest', 'around me', 'close to me', 'near my location', 'find near me'],
            'answer' => "Use the Find Near Me feature on the Explore page. Your browser will ask permission to use your location. It is used only for that search and is never stored. If you decline, the directory still works normally. I can't see or use your location myself.",
            'link' => ['route' => 'explore', 'label' => 'Open Explore'],
        ],
        [
            'id' => 'directions',
            'keywords' => ['directions', 'how to get', 'how do i get', 'route to', 'map', 'location of', 'how far', 'getting there'],
            'answer' => "Each destination page has a map and a directions link that opens the destination's location. Open the place you are interested in from Explore to see them. Distances shown by iTOUR are straight-line distances, not road distances.",
            'link' => ['route' => 'explore', 'label' => 'Open Explore'],
        ],
        [
            'id' => 'feedback',
            'keywords' => ['feedback', 'review', 'reviews', 'rating', 'rate', 'complain', 'complaint', 'suggestion', 'comment'],
            'answer' => 'You can share your experience without creating an account. Open a destination or establishment and submit your rating and feedback, or use the general feedback page. Feedback helps the Provincial Tourism Office improve tourism services.',
            'link' => ['route' => 'feedback.create', 'label' => 'Give feedback'],
        ],
        [
            'id' => 'qr_checkin',
            'keywords' => ['qr', 'qr code', 'check in', 'check-in', 'checkin', 'register arrival', 'arrival', 'scan'],
            'answer' => "Tourism establishments display a QR code. Scan it with your phone camera to open the check-in form, enter your group's details, and submit. No account is needed. Check-in records help the province count tourist arrivals.",
        ],
        [
            'id' => 'emergency',
            'keywords' => ['emergency', 'hotline', 'hotlines', 'police', 'ambulance', 'rescue', 'hospital'],
            'answer' => 'Emergency contact numbers are listed in the footer of the iTOUR website. In a life-threatening emergency, contact your local emergency services immediately.',
        ],
        [
            'id' => 'privacy',
            'keywords' => ['privacy', 'personal data', 'my data', 'location data', 'cookies'],
            'answer' => 'iTOUR does not need an account for tourists. Your current location is used only for a nearby search and is never stored. You can read more on the privacy page.',
            'link' => ['route' => 'privacy', 'label' => 'Read the privacy notice'],
        ],
        [
            'id' => 'install_app',
            // The multi-word phrases outrank the single word "itour" of the about entry.
            'keywords' => ['install', 'install the app', 'install itour', 'add to home screen', 'offline', 'itour offline', 'work offline', 'browse offline', 'without internet', 'no internet', 'pwa'],
            'answer' => "iTOUR can be installed like an app: in your browser's menu, choose Install or Add to Home Screen. Without a connection, you may be able to browse a copy of the published tourism directory saved on your device during an earlier visit. It is kept for up to 24 hours and may be out of date. Live chatbot answers, maps, directions, photos, feedback, QR check-in and other features need a connection.",
        ],
    ],
];
