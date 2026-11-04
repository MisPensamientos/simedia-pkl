<?php

/**
 * The provinces the Accounts setup wizard offers.
 *
 * The list follows the 38 provinces that exist since the 2022 split of Papua, ordered by island so
 * the picker can group them without a second source. `id` is only used by the picker; the account
 * row stores the `name`, which is what the table shows and what the API validates against.
 *
 * This is reference data, not configuration a deployment changes: it lives here so the server and
 * the browser agree on one list.
 */
return [

    'provinces' => [
        ['id' => 'id-aceh', 'name' => 'Aceh', 'island' => 'Sumatera'],
        ['id' => 'id-sumatera-utara', 'name' => 'Sumatera Utara', 'island' => 'Sumatera'],
        ['id' => 'id-sumatera-barat', 'name' => 'Sumatera Barat', 'island' => 'Sumatera'],
        ['id' => 'id-riau', 'name' => 'Riau', 'island' => 'Sumatera'],
        ['id' => 'id-kepulauan-riau', 'name' => 'Kepulauan Riau', 'island' => 'Sumatera'],
        ['id' => 'id-jambi', 'name' => 'Jambi', 'island' => 'Sumatera'],
        ['id' => 'id-sumatera-selatan', 'name' => 'Sumatera Selatan', 'island' => 'Sumatera'],
        ['id' => 'id-kepulauan-bangka-belitung', 'name' => 'Kepulauan Bangka Belitung', 'island' => 'Sumatera'],
        ['id' => 'id-bengkulu', 'name' => 'Bengkulu', 'island' => 'Sumatera'],
        ['id' => 'id-lampung', 'name' => 'Lampung', 'island' => 'Sumatera'],

        ['id' => 'id-banten', 'name' => 'Banten', 'island' => 'Jawa'],
        ['id' => 'id-dki-jakarta', 'name' => 'DKI Jakarta', 'island' => 'Jawa'],
        ['id' => 'id-jawa-barat', 'name' => 'Jawa Barat', 'island' => 'Jawa'],
        ['id' => 'id-jawa-tengah', 'name' => 'Jawa Tengah', 'island' => 'Jawa'],
        ['id' => 'id-di-yogyakarta', 'name' => 'DI Yogyakarta', 'island' => 'Jawa'],
        ['id' => 'id-jawa-timur', 'name' => 'Jawa Timur', 'island' => 'Jawa'],

        ['id' => 'id-bali', 'name' => 'Bali', 'island' => 'Bali dan Nusa Tenggara'],
        ['id' => 'id-nusa-tenggara-barat', 'name' => 'Nusa Tenggara Barat', 'island' => 'Bali dan Nusa Tenggara'],
        ['id' => 'id-nusa-tenggara-timur', 'name' => 'Nusa Tenggara Timur', 'island' => 'Bali dan Nusa Tenggara'],

        ['id' => 'id-kalimantan-barat', 'name' => 'Kalimantan Barat', 'island' => 'Kalimantan'],
        ['id' => 'id-kalimantan-tengah', 'name' => 'Kalimantan Tengah', 'island' => 'Kalimantan'],
        ['id' => 'id-kalimantan-selatan', 'name' => 'Kalimantan Selatan', 'island' => 'Kalimantan'],
        ['id' => 'id-kalimantan-timur', 'name' => 'Kalimantan Timur', 'island' => 'Kalimantan'],
        ['id' => 'id-kalimantan-utara', 'name' => 'Kalimantan Utara', 'island' => 'Kalimantan'],

        ['id' => 'id-sulawesi-utara', 'name' => 'Sulawesi Utara', 'island' => 'Sulawesi'],
        ['id' => 'id-gorontalo', 'name' => 'Gorontalo', 'island' => 'Sulawesi'],
        ['id' => 'id-sulawesi-tengah', 'name' => 'Sulawesi Tengah', 'island' => 'Sulawesi'],
        ['id' => 'id-sulawesi-barat', 'name' => 'Sulawesi Barat', 'island' => 'Sulawesi'],
        ['id' => 'id-sulawesi-selatan', 'name' => 'Sulawesi Selatan', 'island' => 'Sulawesi'],
        ['id' => 'id-sulawesi-tenggara', 'name' => 'Sulawesi Tenggara', 'island' => 'Sulawesi'],

        ['id' => 'id-maluku', 'name' => 'Maluku', 'island' => 'Maluku'],
        ['id' => 'id-maluku-utara', 'name' => 'Maluku Utara', 'island' => 'Maluku'],

        ['id' => 'id-papua', 'name' => 'Papua', 'island' => 'Papua'],
        ['id' => 'id-papua-barat', 'name' => 'Papua Barat', 'island' => 'Papua'],
        ['id' => 'id-papua-barat-daya', 'name' => 'Papua Barat Daya', 'island' => 'Papua'],
        ['id' => 'id-papua-tengah', 'name' => 'Papua Tengah', 'island' => 'Papua'],
        ['id' => 'id-papua-pegunungan', 'name' => 'Papua Pegunungan', 'island' => 'Papua'],
        ['id' => 'id-papua-selatan', 'name' => 'Papua Selatan', 'island' => 'Papua'],
    ],

];
