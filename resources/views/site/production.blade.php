@extends('layouts.site')

@section('title', $site->text($locale, 'common', 'production_title'))

@section('content')
    @php
        $english = $locale === 'en';
        $uzbek = $locale === 'uz';
        $moreLabel = $english ? 'Learn more' : ($uzbek ? 'Batafsil' : 'Подробнее');
        $capacities = $uzbek
            ? [
                ['+', '4 000', 'tonna', 'ip-kalava', 'Ishlab chiqariladigan mahsulot turlari'],
                ['', '300', 'tonna gacha', 'trikotaj mato', 'QATTIQ QOTISHMALAR: mashinasozlik, aviatsiya, kemasozlik va boshqa transport sohalari uchun quvurlar, sterjenlar va profillar'],
                ['+', '3 500', 'tonna', 'bo‘yalgan mato', 'YUMSHOQ QOTISHMALAR: qurilish, ko‘priksozlik va transport uchun buyurtmachi chizmalariga muvofiq standart profillar'],
                ['', '9 000 000', 'gacha', 'tayyor kiyim', 'Rossiya Federatsiyasi va xorijdagi buyurtmachilar uchun ishlab chiqariladi'],
            ]
            : ($english
                ? [
                ['+', '4,000', 'tons', 'of yarn', 'Product nomenclature'],
                ['', '300', 'tons Up to', 'of knitted fabrics', 'HARD ALLOYS: pipes, rods and profiles for engineering, aviation, shipbuilding and other transport sectors'],
                ['+', '3,500', 'tons', 'of dyed fabrics', 'SOFT ALLOYS: standard profiles made to customer drawings for construction, bridge engineering and transport'],
                ['', '9,000,000', 'Up to', 'finished garments', 'Manufactured for customers in the Russian Federation and abroad'],
                ]
                : [
                ['+', '4 000', 'тонн', 'пряжи', 'Номенклатура производимой продукции'],
                ['до', '300', 'тонн', 'трикотажных полотен', 'HARD ALLOYS: трубы, прутки, профили для машиностроения, авиации, судостроения и других отраслей транспорта'],
                ['+', '3 500', 'тонн', 'окрашенных тканей', 'SOFT ALLOYS: стандартный профиль по чертежам заказчика для строительства, мостостроения и транспорта'],
                ['до', '9 000 000', '', 'готовых изделий', 'Для заказчиков Российской Федерации и зарубежных стран'],
                ]);
    @endphp

    <section class="page-hero image-hero production-hero">
        <img src="{{ $site->media('production_hero') }}" alt="" fetchpriority="high">
        <div class="page-hero-shade"></div>
        <h1>{{ $site->text($locale, 'production', 'page_heading') }}</h1>
    </section>

    <section class="content-section production-complex">
        <div class="section-shell">
            <div class="section-heading">
                <h2>{{ $site->text($locale, 'production', 'complex_heading') }}</h2>
                <p>{{ $site->text($locale, 'production', 'complex_intro') }}</p>
                <a class="text-button" href="{{ route('site.page', ['locale' => $locale, 'page' => 'products']) }}">{{ $english ? 'Our products' : ($uzbek ? 'Mahsulotlarimiz' : 'Наша продукция') }} <span><x-arrow direction="se" /></span></a>
            </div>
            <div class="facility-grid">
                @foreach ($cmsFacilities as $facility)
                    @php($name = $facility->localized($locale, 'name'))
                    <article class="facility-card">
                        <img src="{{ $facility::publicUrl($facility->image_path) }}" alt="{{ $name }}" loading="lazy">
                        <div>
                            <h3>{{ $name }}</h3>
                            <p>{{ $facility->localized($locale, 'summary') }}</p>
                            <span class="facility-card-more">{{ $moreLabel }} <span aria-hidden="true"><x-arrow /></span></span>
                        </div>
                        <button type="button" class="facility-card-trigger" data-facility-open="facility-{{ $facility->id }}" aria-label="{{ $name }}: {{ $moreLabel }}"></button>
                    </article>
                @endforeach
            </div>

            @foreach ($cmsFacilities as $facility)
                @php($name = $facility->localized($locale, 'name'))
                @php($photos = $facility->photoPaths())
                <dialog class="facility-dialog" id="facility-{{ $facility->id }}" aria-labelledby="facility-{{ $facility->id }}-title">
                    <div class="facility-dialog-panel">
                        <div class="facility-dialog-header">
                            <h3 id="facility-{{ $facility->id }}-title">{{ $name }}</h3>
                            <button type="button" class="facility-dialog-close" data-facility-close aria-label="{{ $english ? 'Close' : ($uzbek ? 'Yopish' : 'Закрыть') }}">×</button>
                        </div>
                        <div class="facility-dialog-photos" data-photos="{{ count($photos) }}">
                            @foreach ($photos as $photo)
                                <img src="{{ $facility::publicUrl($photo) }}" alt="{{ $name }}" loading="lazy">
                            @endforeach
                        </div>
                        <p>{{ $facility->localized($locale, 'summary') }}</p>
                        @if ($facility->detailLines($locale) !== [])
                            <ul>
                                @foreach ($facility->detailLines($locale) as $detail)
                                    <li>{{ $detail }}</li>
                                @endforeach
                            </ul>
                        @endif
                    </div>
                </dialog>
            @endforeach
        </div>
    </section>

    <section class="capacity-feature">
        <div class="capacity-feature-copy">
            <p class="eyebrow">GURLAN GLOBAL TEKS</p>
            <h2>{{ $site->text($locale, 'production', 'capacity_heading') }}</h2>
            <p>{{ $english ? 'The company’s total production capacity supports a full-cycle textile process, from yarn to finished garments. Each year, the enterprise produces thousands of tons of products that meet international quality standards.' : ($uzbek ? 'Kompaniyaning umumiy quvvati ip-kalavadan tayyor kiyimgacha bo‘lgan to‘liq tekstil ishlab chiqarish siklini ta’minlaydi. Korxonada har yili xalqaro sifat standartlariga javob beradigan minglab tonna mahsulot ishlab chiqariladi.' : 'Суммарные производственные мощности компании обеспечивают полный цикл текстильного производства — от пряжи до готовой продукции. Ежегодно предприятие выпускает тысячи тонн продукции, включая пряжу, ткани и готовые изделия, соответствующие международным стандартам качества.') }}</p>
        </div>
        <img src="{{ $site->media('production_capacity') }}" alt="{{ $english ? 'Textile factory' : ($uzbek ? 'Tekstil ishlab chiqarish' : 'Текстильное производство') }}" loading="lazy">
    </section>

    <section class="content-section capacity-section">
        <div class="section-shell">
            <div class="section-heading">
                <h2>{{ $site->text($locale, 'production', 'annual_heading') }}</h2>
                <p>{{ $english ? 'Modern technology and production scale enable stable supplies to international markets.' : ($uzbek ? 'Zamonaviy texnologiyalar va ishlab chiqarish ko‘lami xalqaro bozorlarga barqaror yetkazib berish imkonini beradi.' : 'Современные технологии и масштаб производства позволяют обеспечивать стабильные поставки на международные рынки.') }}</p>
            </div>
            <div class="capacity-grid">
                @foreach ($capacities as $capacity)
                    <article class="capacity-card">
                        <h3>
                            <span>{{ $capacity[0] }}</span>
                            <span data-count-up>{{ $capacity[1] }}</span>
                            <span>{{ $capacity[2] }}</span>
                        </h3>
                        <strong>{{ $capacity[3] }}</strong>
                        <p>{{ $capacity[4] }}</p>
                    </article>
                @endforeach
            </div>
        </div>
    </section>

    <section class="content-section certification-section">
        <div class="section-shell certification-layout">
            <div class="section-heading">
                <p class="eyebrow">{{ $english ? 'OUR STANDARDS' : ($uzbek ? 'BIZNING STANDARTLAR' : 'НАШИ СТАНДАРТЫ') }}</p>
                <h2>{{ $site->text($locale, 'production', 'quality_heading') }}</h2>
                <p>{{ $english ? 'Modern technologies, quality control at every stage and responsible resource management allow us to offer competitive products for the global market.' : ($uzbek ? 'Zamonaviy texnologiyalar, barcha bosqichlarda sifat nazorati va resurslardan mas’uliyatli foydalanish jahon bozoriga raqobatbardosh mahsulot taklif qilish imkonini beradi.' : 'Современные технологии, контроль качества на всех этапах производства и ответственное отношение к ресурсам позволяют выпускать конкурентоспособную продукцию для глобального рынка.') }}</p>
                <p>{{ $english ? 'Transparency, environmental responsibility and continuous process improvement guide our work with international partners.' : ($uzbek ? 'Xalqaro hamkorlar bilan ishimiz shaffoflik, ekologik mas’uliyat va jarayonlarni uzluksiz takomillashtirish tamoyillariga asoslanadi.' : 'Наша деятельность основана на принципах прозрачности, экологической ответственности и постоянного совершенствования процессов.') }}</p>
            </div>
            <div class="certificate-list">
                <article class="certificate-card">
                    <div><h3>OEKO-TEX®</h3><p>{{ $english ? 'Textile product safety certificate' : ($uzbek ? 'Tekstil mahsulotlari xavfsizligi sertifikati' : 'Сертификат безопасности текстильной продукции') }}</p></div>
                    <a href="{{ asset('gurlan-assets/files/oeko.PDF') }}" target="_blank" rel="noopener noreferrer">{{ $english ? 'Download' : ($uzbek ? 'Yuklab olish' : 'Скачать') }} <x-arrow /></a>
                </article>
                <article class="certificate-card">
                    <div><h3>SEDEX</h3><p>{{ $english ? 'Ethical and responsible business standard' : ($uzbek ? 'Axloqiy va mas’uliyatli biznes standarti' : 'Стандарт этичной и ответственной деловой практики') }}</p></div>
                    <a href="{{ asset('gurlan-assets/files/sedex.PDF') }}" target="_blank" rel="noopener noreferrer">{{ $english ? 'Download' : ($uzbek ? 'Yuklab olish' : 'Скачать') }} <x-arrow /></a>
                </article>
            </div>
        </div>
    </section>
@endsection
