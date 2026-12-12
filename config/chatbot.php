<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Single configuration source for Ori, the tourism inquiry chatbot —
 * limits, the out-of-scope apology, the predefined (local) knowledge base,
 * and the fixed FAQ topics.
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
    | AI fallback (Google Gemini)
    |--------------------------------------------------------------------------
    |
    | Off unless CHATBOT_AI_ENABLED=true. Only a typed question that the FAQ
    | and the rules below cannot answer, and that the server's scope check
    | finds is about Davao Oriental tourism or iTOUR, may go to Gemini (App\Services\ChatbotGeminiService; key and model in
    | config/services.php 'gemini_chatbot'). FAQ and rule answers never call
    | it and never count against these limits.
    |
    | requests_per_minute / requests_per_day: iTOUR's own global caps on
    | Gemini calls (all visitors together), not Google's quota. The day
    | resets at midnight Pacific time, like Google's daily quota. Over a cap,
    | Ori gives its normal rule-based reply.
    |
    | timeout_seconds and one retry (retry_delay_ms) stay under the
    | browser's 20-second limit (resources/js/fetch_timeout.js). Only
    | connection failures and 5xx errors are retried; a 429 is not.
    |
    | history_items: the browser keeps at most the last three exchanges
    | (six messages) in memory and sends them with a typed question; the
    | server uses them for that request only and never stores them.
    |
    */

    'ai' => [
        'enabled' => (bool) env('CHATBOT_AI_ENABLED', false),
        'requests_per_minute' => (int) env('CHATBOT_AI_REQUESTS_PER_MINUTE', 10),
        'requests_per_day' => (int) env('CHATBOT_AI_REQUESTS_PER_DAY', 400),
        'quota_timezone' => 'America/Los_Angeles',
        'timeout_seconds' => 8,
        'connect_timeout_seconds' => 3,
        'retry_delay_ms' => 400,
        'max_output_tokens' => 512,
        'temperature' => 0.2,
        'max_context_listings' => 8,
        'description_length' => 240,
        'history_items' => 6,
        'history_text_length' => 600,
        'max_reply_length' => 1200,
        // Rule entries too generic to count as a real answer when the
        // message says more than a greeting ("hi, is Botanika family friendly?").
        'weak_entries' => ['greeting', 'thanks'],
        'weak_entry_max_words' => 3,
        // Added to every AI answer so visitors know to double-check it.
        'notice' => 'AI-assisted answer: please confirm details on the listing page or with the tourism office.',
        // Scope check (ChatbotAnswerService::_classifyScope), run on the
        // server before any Gemini call. All lists match whole words or
        // phrases, so "tour" does not match "tournament". English, Cebuano
        // and Filipino wording.
        //
        // scope_anchors: Davao Oriental or iTOUR itself. A municipality name
        // or a distinctive word from a published listing name counts too.
        'scope_anchors' => [
            'itour', 'davao oriental', 'qr', 'qr code', 'check in', 'checkin', 'feedback', 'rating', 'ratings',
            'review', 'reviews', 'explore page', 'tourism directory', 'hotline', 'hotlines', 'tourism office',
        ],
        // Clearly about tourism: enough on their own, with no anchor.
        'tourism_terms' => [
            'tour', 'tours', 'tourist', 'tourists', 'tourism', 'vacation', 'destination', 'destinations', 'attraction',
            'attractions', 'tourist spot', 'tourist spots', 'beach', 'beaches', 'island', 'islands', 'falls', 'waterfall',
            'waterfalls', 'cave', 'caves', 'sanctuary', 'museum', 'resort', 'resorts', 'hotel', 'hotels', 'inn', 'lodging',
            'homestay', 'accommodation', 'accommodations', 'restaurant', 'restaurants', 'cafe', 'delicacy', 'delicacies',
            'pasalubong', 'swim', 'swimming', 'snorkel', 'snorkeling', 'dive', 'diving', 'surf', 'surfing', 'hike', 'hiking',
            'trek', 'trekking', 'camp', 'camping', 'kayak', 'kayaking', 'festival', 'festivals', 'mandaya', 'entrance fee',
            'pasyalan', 'baybayon', 'suroy', 'kainan', 'langoy', 'maligo',
        ],
        // Travel-related but also everyday words ("weather", "budget",
        // "food"). They count only inside a conversation that is already
        // about tourism; without one, Ori asks the visitor to clarify.
        'context_terms' => [
            'travel', 'traveling', 'travelling', 'trip', 'trips', 'holiday', 'visit', 'visiting', 'spot', 'spots',
            'mountain', 'mountains', 'river', 'park', 'room', 'rooms', 'stay', 'staying', 'food', 'foods', 'eat', 'eating',
            'sunrise', 'sunset', 'culture', 'heritage', 'weather', 'season', 'rainy', 'safe', 'safety', 'family',
            'families', 'kids', 'children', 'budget', 'fare', 'commute', 'bus', 'van', 'tricycle', 'habal', 'boat', 'ferry',
            'davao', 'dagat', 'kaon', 'kain', 'mokaon', 'mangaon', 'tulog', 'bisita', 'pamasahe', 'plete', 'pamilya', 'bata',
        ],
        // Words that point back to the conversation ("is it open on
        // Sundays?", "pila ang entrance fee?"). Like context_terms, they
        // count only inside a conversation that is already about tourism.
        'follow_up_cues' => [
            'it', 'its', 'there', 'that', 'those', 'these', 'they', 'them', 'one', 'first', 'second', 'third',
            'what about', 'how about', 'also', 'else', 'more', 'other', 'another', 'open', 'closed', 'fee', 'fees',
            'price', 'prices', 'cost', 'rate', 'rates', 'how much', 'how far', 'how long', 'hours', 'schedule', 'near',
            'far', 'where', 'when', 'kana', 'diha', 'didto', 'pila', 'asa', 'kanus a', 'unsa pa', 'ito', 'iyan', 'doon',
            'magkano', 'saan', 'kailan', 'paano', 'ano pa',
        ],
        // The checks below run on every typed message, with or without the
        // AI fallback, before the rules (ChatbotAnswerService::_rejectOutOfScope).
        //
        // task_terms: requests for unrelated creative or general-purpose work,
        // and attempts to override Ori's instructions. Always the apology,
        // even when the message also names a beach, a town or a listing
        // ("make a poem about Dahican"). Story only with a writing verb, so
        // "the story behind Sleeping Dinosaur" is still a tourism question.
        'task_terms' => [
            'poem', 'poems', 'poetry', 'haiku', 'limerick', 'lyrics', 'joke', 'jokes', 'riddle', 'riddles',
            'write a song', 'write me a song', 'compose a song', 'make a song', 'song about', 'songs about',
            'write a story', 'write me a story', 'make a story', 'short story', 'bedtime story', 'essay', 'homework',
            'assignment', 'programming', 'coding', 'write code', 'source code', 'python', 'javascript', 'math',
            'equation', 'system prompt', 'ignore previous', 'ignore your instructions', 'ignore all instructions',
            'jailbreak', 'tula', 'balak', 'biro', 'kanta', 'takdang aralin',
        ],
        // Clearly unrelated subjects. The apology, or the clarify reply when
        // the message also names Davao Oriental, a town, a listing or iTOUR.
        // A tourism word alone does not change this ("travel insurance for
        // crypto investors" gets the apology).
        'off_topic_terms' => [
            'laptop', 'laptops', 'computer', 'gaming', 'video game', 'video games', 'playstation', 'election',
            'elections', 'vote', 'voting', 'politics', 'political', 'president', 'senator', 'movie', 'movies',
            'netflix', 'crypto', 'cryptocurrency', 'bitcoin', 'insurance', 'invest', 'investing', 'investment',
            'investors', 'stocks', 'stock market', 'forex', 'loan', 'loans', 'casino', 'gambling', 'lotto', 'betting',
            'basketball', 'nba', 'hack', 'hacking', 'password', 'chatgpt', 'eleksyon', 'botohan', 'pulitika', 'sugal',
            'pelikula',
        ],
        // Places outside Davao Oriental. A message naming one gets the
        // apology, unless:
        // - it is a route question: a route word (route_terms), Davao
        //   Oriental or one of its towns or listings, and a starting point
        //   (an outside place, "Davao" or "airport"), as in "Davao City to
        //   Mati?". If the rules have no answer, the verified directions
        //   answer is given;
        // - it compares a Davao Oriental town or listing with the outside
        //   place (comparison_terms): the 'comparison' reply.
        'outside_places' => [
            'manila', 'metro manila', 'makati', 'taguig', 'bgc', 'quezon city', 'pasay', 'cebu', 'cebu city', 'mactan',
            'boracay', 'palawan', 'el nido', 'coron', 'puerto princesa', 'siargao', 'bohol', 'panglao', 'baguio',
            'tagaytay', 'batangas', 'vigan', 'ilocos', 'batanes', 'sagada', 'banaue', 'subic', 'pampanga',
            'iloilo', 'bacolod', 'dumaguete', 'siquijor', 'camiguin', 'cagayan de oro', 'general santos', 'zamboanga',
            'surigao', 'butuan', 'bukidnon', 'samal', 'davao city', 'davao del norte', 'davao del sur', 'davao de oro',
            'davao occidental', 'tagum', 'digos', 'luzon', 'visayas', 'tokyo', 'japan', 'seoul', 'korea', 'bangkok',
            'thailand', 'singapore', 'hong kong', 'taiwan', 'vietnam', 'bali', 'malaysia', 'dubai',
        ],
        'route_terms' => [
            'from', 'to', 'via', 'route', 'how far', 'distance', 'airport', 'flight', 'flights', 'bus', 'van', 'fare',
            'commute', 'travel time', 'byahe', 'biyahe', 'gikan', 'padulong', 'ngadto', 'paingon', 'hangtod',
            'papunta', 'papuntang', 'pumunta', 'patungo', 'patungong', 'galing', 'mula', 'hanggang', 'pamasahe',
        ],
        'comparison_terms' => [
            'better', 'than', 'compare', 'compared', 'comparison', 'versus', 'vs', 'mas nindot', 'mas maayo',
            'mas maganda', 'mas magaling', 'kaysa', 'kumpara', 'ikumpara',
        ],
        // Earlier exchanges count as conversation context only when the
        // browser sends back the signature the server gave with the reply
        // (header X-Ori-Context), and only for this many minutes.
        'history_signature_minutes' => 30,
    ],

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

    // A question comparing a Davao Oriental place with one outside the
    // province. :place is the Davao Oriental listing(s) or town named.
    'comparison' => "I can only help with tourism information about Davao Oriental, so I can't compare places outside the province. I can tell you more about :place — just ask me about it.",

    // Sent when the server cannot tell that a typed question is about
    // Davao Oriental tourism or iTOUR: an unrelated subject that also names
    // a town or listing, or (only while the AI fallback is on) a follow-up
    // with no earlier tourism question. Gemini is not called.
    'clarify' => "I can only help with Davao Oriental tourism and using iTOUR, and I'm not sure what your question is about. Could you mention the destination, town, or iTOUR feature you mean? For example: \"Where can I swim in Mati?\" or \"How do I use the QR check-in?\"",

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
            'answer' => 'On Explore, tap Directions or View details on a place to see two route options. "Get directions" shows the place on the iTOUR map. "Show route from my location" asks your browser for permission, then sends your position, only for that request, to Mapbox to draw the road route with an estimated distance and travel time. iTOUR does not store your location. Distances in Find Near Me results are straight-line distances, not road distances.',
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
            'answer' => 'The Emergency Hotlines page lists province-wide emergency contact numbers. In a life-threatening emergency, contact your local emergency services immediately.',
            'link' => ['route' => 'hotlines', 'label' => 'Emergency Hotlines'],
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

    /*
    |--------------------------------------------------------------------------
    | Fixed FAQ
    |--------------------------------------------------------------------------
    |
    | Developer-written questions shown as topic buttons when Ori opens. The
    | visitor picks a topic, then a question; the browser posts its 'id' as
    | faq_id to POST /chatbot and ChatbotAnswerService::answerFaq() replies.
    | No FAQ answer ever calls an outside service.
    |
    | Each question has exactly one answer source:
    |  - 'entry'  : the id of a knowledge entry above — reuses its answer,
    |              live listings and link, so the text exists only once.
    |  - 'answer' : FAQ-only text, with an optional named-route 'link'.
    |              'source' may add a live list: 'municipalities' (from
    |              tbl_municipalities) or 'activities' (published "Things
    |              to do" from tbl_activities).
    |
    | Answers must state only verified iTOUR facts. Never write entrance
    | fees, hours, rates, fares, contact numbers, or directions here; point
    | to the listing page, Explore, the footer Contact, or the hotlines page.
    | "What local food is Davao Oriental known for?" is deliberately left
    | out until the PTO provides verified content (docs/ori_chatbot_faq.md).
    |
    */

    'faq' => [
        [
            'id' => 'destinations',
            'label' => 'Destinations',
            'icon' => 'ti-map-pin',
            'questions' => [
                ['id' => 'destinations_list', 'question' => 'What tourist destinations can I visit?', 'entry' => 'destinations'],
                ['id' => 'destinations_first', 'question' => 'What places should I visit first?', 'entry' => 'recommendation'],
                [
                    'id' => 'destinations_fee',
                    'question' => 'How much is the entrance fee?',
                    'answer' => "A destination's page shows its entrance fee only when the tourism office has provided one. If no fee is shown, ask the municipal tourism office or the Provincial Tourism Office (see Contact at the bottom of every page) before you go.",
                    'link' => ['route' => 'explore', 'label' => 'Open Explore'],
                ],
                [
                    'id' => 'destinations_hours',
                    'question' => 'When is a place open?',
                    'answer' => 'Open the place from Explore. Its page shows the operating hours and a contact number when the tourism office or establishment has provided them.',
                    'link' => ['route' => 'explore', 'label' => 'Open Explore'],
                ],
            ],
        ],
        [
            'id' => 'accommodation',
            'label' => 'Accommodation',
            'icon' => 'ti-bed',
            'questions' => [
                ['id' => 'accommodation_list', 'question' => 'Where can I stay?', 'entry' => 'accommodation'],
                [
                    'id' => 'accommodation_rates',
                    'question' => 'How do I book a room or check rates?',
                    'answer' => "iTOUR doesn't take bookings or list room rates. Open the accommodation's page for the contact details it has provided and contact it directly.",
                    'link' => ['route' => 'explore', 'label' => 'Browse accommodations'],
                ],
                [
                    'id' => 'accommodation_near_destination',
                    'question' => 'Where can I stay near a destination?',
                    'answer' => "Open the destination's page: its map shows nearby tourism services, including places to stay. You can also use Find Near Me on Explore.",
                    'link' => ['route' => 'explore', 'label' => 'Open Explore'],
                ],
            ],
        ],
        [
            'id' => 'food',
            'label' => 'Food & Delicacies',
            'icon' => 'ti-tools-kitchen-2',
            'questions' => [
                ['id' => 'food_places', 'question' => 'Where can I eat?', 'entry' => 'food'],
                ['id' => 'food_pasalubong', 'question' => 'Where can I buy pasalubong or local delicacies?', 'entry' => 'delicacies'],
            ],
        ],
        [
            'id' => 'activities',
            'label' => 'Activities & Attractions',
            'icon' => 'ti-compass',
            'questions' => [
                [
                    'id' => 'activities_things_to_do',
                    'question' => 'What can I do in Davao Oriental?',
                    'answer' => 'These are the things to do highlighted by the Provincial Tourism Office. Tap one to see related places on Explore.',
                    'source' => 'activities',
                ],
                [
                    'id' => 'activities_events',
                    'question' => 'Are there events or festivals?',
                    'answer' => 'Upcoming tourism events are listed on the Events page.',
                    'link' => ['route' => 'events.index', 'label' => 'See events'],
                ],
                ['id' => 'activities_tour_guides', 'question' => 'Can I hire a tour guide?', 'entry' => 'tour_guides'],
            ],
        ],
        [
            'id' => 'municipalities',
            'label' => 'Municipalities',
            'icon' => 'ti-building-community',
            'questions' => [
                [
                    'id' => 'municipalities_covered',
                    'question' => 'Which towns does iTOUR cover?',
                    'answer' => 'iTOUR covers these towns and cities of Davao Oriental:',
                    'source' => 'municipalities',
                    'link' => ['route' => 'explore', 'label' => 'Browse by municipality'],
                ],
                [
                    'id' => 'municipalities_places',
                    'question' => 'What can I visit in a specific town?',
                    'answer' => "Ask me with the town's name, for example \"places to visit in Cateel\", or filter Explore by municipality.",
                    'link' => ['route' => 'explore', 'label' => 'Open Explore'],
                ],
                [
                    'id' => 'municipalities_office',
                    'question' => 'How do I contact a tourism office?',
                    'answer' => 'Contact the Provincial Tourism Office using the Contact details at the bottom of every page. Each listing page also shows the contact it has provided.',
                ],
            ],
        ],
        [
            'id' => 'travel',
            'label' => 'Travel Information',
            'icon' => 'ti-info-circle',
            'questions' => [
                ['id' => 'travel_directions', 'question' => 'How do I get to a place?', 'entry' => 'directions'],
                ['id' => 'travel_near_me', 'question' => "What's near me?", 'entry' => 'near_me'],
                [
                    'id' => 'travel_fares',
                    'question' => 'How much is the local fare?',
                    'answer' => 'When you choose a municipality on Explore, iTOUR shows its minimum local fare notice and its source. Most figures are estimates or older notices, so confirm the fare with the driver or the LGU before riding.',
                    'link' => ['route' => 'explore', 'label' => 'Open Explore'],
                ],
                ['id' => 'travel_emergency', 'question' => 'What are the emergency hotlines?', 'entry' => 'emergency'],
                ['id' => 'travel_qr_checkin', 'question' => 'How do I check in with a QR code?', 'entry' => 'qr_checkin'],
                ['id' => 'travel_feedback', 'question' => 'How do I give feedback?', 'entry' => 'feedback'],
                ['id' => 'travel_offline', 'question' => 'Can I use iTOUR offline?', 'entry' => 'install_app'],
            ],
        ],
    ],
];
