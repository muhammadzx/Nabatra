@extends('jordan.layout')
@section('title', 'Image credits · Nabatra Smart Tourism')
@section('content')
<main id="main" class="platform credits">
    @include('jordan.live.banner', ['heading' => 'Image credits', 'eyebrow' => 'Nabatra Smart Tourism', 'scene' => 'heritage', 'summary' => 'The Petra hero, Wadi Rum and Dead Sea illustrations, and stylized terrain are from the supplied Jordan Landing V4 template. The template describes its original imagery as AI-generated.'])
    <section class="panel">
        <h2>Photography</h2>
        <p>Wikimedia Commons photographs were resized and re-encoded to WebP. Listing images illustrate the type of experience in the demo.</p>
        <ul>
        @foreach ([
            ['The Oval Plaza', 'Kariman Mango', 'The_Oval_Plaza.jpg', 'by-sa/4.0'],
            ['Amman Citadel', 'David Bjorgen', 'Amman_Citadel.jpg', 'by-sa/3.0'],
            ['Aqaba Marine Park, Jordan', 'Rob', 'Aqaba_Marine_Park,_Jordan.jpg', 'by/2.0'],
            ['Dana Reserve 07', 'Bernard Gagnon', 'Dana_Reserve_07.jpg', 'by-sa/3.0'],
            ['Ajloun Castle Circuit – Panorama From Castle', 'hikinginjordan', '05_Ajloun_Castle_Circuit_-_Panorama_From_Castle_-_panoramio.jpg', 'by-sa/3.0'],
            ['Wadi Rum Traditional Desert Bedouin Camp in Jordan', 'Irina Alexandra S.', 'Wadi_Rum_Traditional_Desert_Bedouin_Camp_in_Jordan.jpg', 'by-sa/4.0'],
            ['Mansaf', 'Ben Meyer', 'Mansaf.jpg', 'by-sa/4.0'],
            ['Al-Siq, Petra', 'Bernard Gagnon', 'Al-Siq,_Petra.jpg', 'by-sa/3.0'],
        ] as [$title, $author, $file, $license])
            <li><a class="text-link" href="https://commons.wikimedia.org/wiki/File:{{ rawurlencode($file) }}">{{ $title }}</a> by {{ $author }} · <a class="text-link" href="https://creativecommons.org/licenses/{{ $license }}/">CC {{ strtoupper(str_replace('/', ' ', $license)) }}</a>@if($author === 'Rob') · <a class="text-link" href="https://www.redseaexplorer.com/">Red Sea Explorer</a>@endif</li>
        @endforeach
        </ul>
        <h3>Demo catalog photography</h3>
        <p>These photographs depict Jordanian places and experiences. They illustrate sample listings.</p>
        <ul>
        @foreach ([
            ['Petra Treasury', 'Markv', 'Treasury Petra.jpg'],
            ['Wadi Rum', 'Verity Cridland', '414 Wadi Rum.jpg'],
            ['Jordanian shore of the Dead Sea', 'Alexandermcnabb', 'Dead Sea, Jordanian Shore.jpg'],
            ['Dead Sea satellite view', 'NASA World Wind', 'Dead Sea 1920px.jpg'],
            ['Petra Guest House', null, 'Food at Cave Bar in Petra Guest House (45044562465).jpg'],
            ['Historic Ayla, Aqaba', null, 'Ayla01.JPG'],
            ['Oval Plaza, Jerash', null, '47 Oval Piazza Jerash.jpg'],
            ['Dune climbing, Wadi Rum', null, '424 Dune climbing.jpg'],
            ['Wadi Rum desert', null, '420 Wadi Rum.jpg'],
            ['Bedouin tents, Wadi Rum', null, 'Bedouin tents in Wadi Rum, jordan.jpg'],
            ['Interior of a Bedouin tent, Wadi Rum', 'Daniel Case', 'Interior of a Bedouin tent in Wadi Rum.jpg'],
            ['Breakfast in Ajloun', 'Smart Viral', 'Ajlun Breakfast.jpg'],
            ['Petra Treasury from the Siq', 'Fjmustak', 'Petra treasury.jpg'],
            ['Poppies at Umm Qais', null, '42 Umm Qais poppies.jpg'],
            ['Karak Castle', null, 'Karak 1987 06.jpg'],
            ['Petra Treasury facade detail', 'Dosseman', 'Petra detail of Al Khazneh (The treasury) 1830 panorama.jpg'],
            ['Wadi Rum Visitors’ Centre', null, "401 Wadi Rum Visitors' centre.jpg"],
        ] as [$title, $author, $source])
            <li>{{ $title }}@if($author) by {{ $author }}@endif · <a class="text-link" href="https://commons.wikimedia.org/wiki/File:{{ rawurlencode($source) }}">Original and license</a></li>
        @endforeach
        </ul>
    </section>
    <section class="panel">
        <h2>Fonts and libraries</h2>
        <ul>
            <li>Cairo · <a class="text-link" href="/jordan/vendor/cairo/LICENSE">SIL Open Font License</a></li>
            <li>Plus Jakarta Sans · <a class="text-link" href="/jordan/vendor/jakarta-license.txt">SIL Open Font License</a></li>
            <li>Playfair Display · <a class="text-link" href="/jordan/vendor/playfair-license.txt">SIL Open Font License</a></li>
            <li>Chart.js 4.5.1 · <a class="text-link" href="/jordan/vendor/chart-license.txt">MIT License</a></li>
            <li>Lucide 0.468.0 icons · <a class="text-link" href="/jordan/vendor/lucide-license.txt">ISC and MIT licenses</a></li>
        </ul>
    </section>
</main>
@endsection
