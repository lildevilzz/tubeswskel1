<?php

return [
    'spesialis' => [
        'Gigi',
        'Gigi Spesialis Anak - Pedodontis',
        'Gigi Spesialis Bedah Mulut / Maksilofasial',
        'Gigi Spesialis Gigi Tiruan (Prostodontis)',
        'Gigi Spesialis Kawat Gigi - Orthodontis',
        'Gigi Spesialis Konservasi Gigi / Endodonsi',
        'Gigi Spesialis Penyakit Mulut',
        'Gigi Spesialis Periodonsia',
        'Spesialis Akupuntur Medik',
        'Spesialis Anak',
        'Spesialis Anastesiologi',
        'Spesialis Andrologi',
        'Spesialis Bedah',
        'Spesialis Bedah Anak',
    ],

    'kabkota' => [
        'Labuhanbatu', 'Nias', 'Asahan', 'Batubara', 'Dairi', 'Deli Serdang',
        'Humbang Hasundutan', 'Karo', 'Labuhanbatu Selatan', 'Labuhanbatu Utara', 'Serdang Bedagai',
        'Mandailing Natal', 'Padangsidimpuan', 'Langkat', 'Pematang Siantar', 'Tanjungbalai', 'Simalungun',
        'Samosir', 'Nias Barat', 'Nias Selatan', 'Nias Utara', 'Tapanuli Utara',
        'Tapanuli Selatan', 'Tapanuli Tengah', 'Binjai', 'Padang Lawas', 'Lawas Utara', 'Pakpak Bharat',
        'Gunung Sitoli', 'Toba', 'Sibolga', 'Medan', 'Tebing Tinggi',
    ],

    // diisi nanti kalau data scraping dari temanmu sudah ada
    'rumah_sakit' => [],

    // Konfigurasi predikat RDF untuk filter dokter dan jadwal.
    // URI default ini masih asumsi; sesuaikan dengan ontologi di Fuseki.
    'rdf' => [
        'dokter' => env('SUMUTCARE_RDF_DOKTER', 'https://XtraHealth.id/rs-sumut/ontology#memilikiDokter'),
        'spesialis' => env('SUMUTCARE_RDF_SPESIALIS', 'https://XtraHealth.id/rs-sumut/ontology#spesialisasi'),
        'jadwal' => env('SUMUTCARE_RDF_JADWAL', 'https://XtraHealth.id/rs-sumut/ontology#memilikiJadwal'),
        'hari' => env('SUMUTCARE_RDF_HARI', 'https://XtraHealth.id/rs-sumut/ontology#hariPraktik'),
    ],
];
