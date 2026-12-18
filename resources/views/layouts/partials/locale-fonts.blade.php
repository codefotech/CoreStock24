{{-- Inter has no Arabic, Devanagari, Japanese or Korean glyphs: load a matching Noto Sans only for those languages. --}}
@php($fontByLocale = ['ar' => 'Noto+Sans+Arabic:wght@400;500;600;700', 'hi' => 'Noto+Sans+Devanagari:wght@400;500;600;700', 'ja' => 'Noto+Sans+JP:wght@400;500;600;700', 'ko' => 'Noto+Sans+KR:wght@400;500;600;700'])
@isset($fontByLocale[app()->getLocale()])
    <link href="https://fonts.googleapis.com/css2?family={{ $fontByLocale[app()->getLocale()] }}&display=swap" rel="stylesheet">
@endisset
