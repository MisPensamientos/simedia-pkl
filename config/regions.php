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
 *
 * `keywords` is how a local news edition is chosen. Antara runs one desk per province, but that desk
 * also republishes the national wire (gold price, rupiah, IHSG, football), so the desk alone is not
 * a local list. A story counts as local when its headline names the province or one of the places
 * inside it, which is why these lists carry regencies and cities: "Batola tetapkan karhutla" is
 * Barito Kuala, and its headline never says "Kalimantan Selatan".
 *
 * All keywords are lower-case; matching lower-cases the headline first, and multi-word entries are
 * matched as a phrase.
 *
 * `feed` is that province's Antara desk, when one exists. `feeds` adds verified Detik Regional and
 * Tribunnews Daerah RSS endpoints. Every URL was checked to answer with RSS. A province without a
 * desk still gets an edition, built from the national wire by keywords.
 */
return [

    'provinces' => [
        ['id' => 'id-aceh', 'name' => 'Aceh', 'island' => 'Sumatera', 'feed' => 'https://aceh.antaranews.com/rss/terkini.xml', 'feeds' => ['https://aceh.tribunnews.com/rss'], 'keywords' => [
            'aceh', 'banda aceh', 'sabang', 'lhokseumawe', 'langsa', 'meulaboh', 'sigli', 'takengon', 'calang', 'idi rayeuk',
        ]],
        ['id' => 'id-sumatera-utara', 'name' => 'Sumatera Utara', 'island' => 'Sumatera', 'feed' => 'https://sumut.antaranews.com/rss/terkini.xml', 'feeds' => ['https://www.detik.com/sumut/rss', 'https://medan.tribunnews.com/rss'], 'keywords' => [
            'sumatera utara', 'sumut', 'medan', 'binjai', 'pematang siantar', 'tebing tinggi', 'sibolga', 'padang sidempuan',
            'tanjungbalai', 'gunungsitoli', 'deli serdang', 'karo', 'simalungun', 'asahan', 'labuhanbatu',
        ]],
        ['id' => 'id-sumatera-barat', 'name' => 'Sumatera Barat', 'island' => 'Sumatera', 'feed' => 'https://sumbar.antaranews.com/rss/terkini.xml', 'feeds' => ['https://padang.tribunnews.com/rss'], 'keywords' => [
            'sumatera barat', 'sumbar', 'padang', 'bukittinggi', 'payakumbuh', 'solok', 'pariaman', 'padang panjang',
            'sawahlunto', 'agam', 'tanah datar', 'pesisir selatan', 'pasaman', 'dharmasraya', 'sijunjung',
        ]],
        ['id' => 'id-riau', 'name' => 'Riau', 'island' => 'Sumatera', 'feed' => 'https://riau.antaranews.com/rss/terkini.xml', 'feeds' => ['https://pekanbaru.tribunnews.com/rss'], 'keywords' => [
            'riau', 'pekanbaru', 'dumai', 'bengkalis', 'kampar', 'siak', 'indragiri', 'rokan', 'pelalawan', 'kuansing',
        ]],
        ['id' => 'id-kepulauan-riau', 'name' => 'Kepulauan Riau', 'island' => 'Sumatera', 'feed' => 'https://kepri.antaranews.com/rss/terkini.xml', 'feeds' => ['https://batam.tribunnews.com/rss'], 'keywords' => [
            'kepulauan riau', 'kepri', 'batam', 'tanjungpinang', 'bintan', 'karimun', 'natuna', 'anambas', 'lingga',
        ]],
        ['id' => 'id-jambi', 'name' => 'Jambi', 'island' => 'Sumatera', 'feed' => 'https://jambi.antaranews.com/rss/terkini.xml', 'feeds' => ['https://jambi.tribunnews.com/rss'], 'keywords' => [
            'jambi', 'sungai penuh', 'kerinci', 'merangin', 'bathin', 'muaro', 'tanjung jabung', 'tebo', 'sarolangun',
        ]],
        ['id' => 'id-sumatera-selatan', 'name' => 'Sumatera Selatan', 'island' => 'Sumatera', 'feed' => 'https://sumsel.antaranews.com/rss/terkini.xml', 'feeds' => ['https://www.detik.com/sumbagsel/rss', 'https://palembang.tribunnews.com/rss'], 'keywords' => [
            'sumatera selatan', 'sumsel', 'palembang', 'prabumulih', 'lubuklinggau', 'pagar alam', 'muara enim',
            'lahat', 'musi', 'ogan', 'banyuasin', 'empat lawang',
        ]],
        ['id' => 'id-kepulauan-bangka-belitung', 'name' => 'Kepulauan Bangka Belitung', 'island' => 'Sumatera', 'feed' => 'https://babel.antaranews.com/rss/terkini.xml', 'feeds' => ['https://www.detik.com/sumbagsel/rss', 'https://bangka.tribunnews.com/rss'], 'keywords' => [
            'bangka belitung', 'babel', 'pangkalpinang', 'bangka', 'belitung', 'sungailiat', 'tanjung pandan',
        ]],
        ['id' => 'id-bengkulu', 'name' => 'Bengkulu', 'island' => 'Sumatera', 'feed' => 'https://bengkulu.antaranews.com/rss/terkini.xml', 'feeds' => ['https://www.detik.com/sumbagsel/rss', 'https://bengkulu.tribunnews.com/rss'], 'keywords' => [
            'bengkulu', 'rejang lebong', 'curup', 'seluma', 'kaur', 'lebong', 'muko', 'kepahiang',
        ]],
        ['id' => 'id-lampung', 'name' => 'Lampung', 'island' => 'Sumatera', 'feed' => 'https://lampung.antaranews.com/rss/terkini.xml', 'feeds' => ['https://www.detik.com/sumbagsel/rss', 'https://lampung.tribunnews.com/rss'], 'keywords' => [
            'lampung', 'bandar lampung', 'metro lampung', 'pesawaran', 'pringsewu', 'tanggamus', 'tulang bawang',
            'way kanan', 'lampung timur', 'lampung selatan', 'lampung tengah', 'lampung utara', 'lampung barat',
        ]],

        ['id' => 'id-banten', 'name' => 'Banten', 'island' => 'Jawa', 'feed' => 'https://banten.antaranews.com/rss/terkini.xml', 'feeds' => ['https://banten.tribunnews.com/rss'], 'keywords' => [
            'banten', 'serang', 'cilegon', 'tangerang', 'pandeglang', 'lebak', 'rangkasbitung', 'serpong', 'bintaro',
        ]],
        ['id' => 'id-dki-jakarta', 'name' => 'DKI Jakarta', 'island' => 'Jawa', 'feeds' => ['https://jakarta.tribunnews.com/rss'], 'keywords' => [
            'jakarta', 'jaksel', 'jakpus', 'jakbar', 'jaktim', 'jakut', 'kepulauan seribu', 'monas', 'tanah abang',
        ]],
        ['id' => 'id-jawa-barat', 'name' => 'Jawa Barat', 'island' => 'Jawa', 'feed' => 'https://jabar.antaranews.com/rss/terkini.xml', 'feeds' => ['https://www.detik.com/jabar/rss', 'https://jabar.tribunnews.com/rss'], 'keywords' => [
            'jawa barat', 'jabar', 'bandung', 'bogor', 'bekasi', 'depok', 'cimahi', 'sukabumi', 'cirebon', 'tasikmalaya',
            'garut', 'karawang', 'purwakarta', 'subang', 'sumedang', 'indramayu', 'majalengka', 'cianjur',
            'bandung barat', 'pangandaran', 'cibinong',
        ]],
        ['id' => 'id-jawa-tengah', 'name' => 'Jawa Tengah', 'island' => 'Jawa', 'feed' => 'https://jateng.antaranews.com/rss/terkini.xml', 'feeds' => ['https://www.detik.com/jateng/rss', 'https://jateng.tribunnews.com/rss'], 'keywords' => [
            'jawa tengah', 'jateng', 'semarang', 'solo', 'surakarta', 'magelang', 'pekalongan', 'salatiga', 'tegal',
            'cilacap', 'purwokerto', 'banyumas', 'kudus', 'jepara', 'pati', 'blora', 'sragen', 'karanganyar', 'boyolali',
            'klaten', 'wonogiri', 'temanggung', 'wonosobo', 'kebumen', 'purworejo', 'brebes', 'pemalang', 'batang',
            'kendal', 'demak', 'grobogan', 'rembang', 'sukoharjo',
        ]],
        ['id' => 'id-di-yogyakarta', 'name' => 'DI Yogyakarta', 'island' => 'Jawa', 'feed' => 'https://jogja.antaranews.com/rss/terkini.xml', 'feeds' => ['https://www.detik.com/jogja/rss', 'https://jogja.tribunnews.com/rss'], 'keywords' => [
            'yogyakarta', 'jogja', 'jogjakarta', 'diy', 'sleman', 'bantul', 'gunungkidul', 'kulon progo', 'wonosari', 'wates',
        ]],
        ['id' => 'id-jawa-timur', 'name' => 'Jawa Timur', 'island' => 'Jawa', 'feed' => 'https://jatim.antaranews.com/rss/terkini.xml', 'feeds' => ['https://www.detik.com/jatim/rss', 'https://jatim.tribunnews.com/rss'], 'keywords' => [
            'jawa timur', 'jatim', 'surabaya', 'malang', 'kediri', 'blitar', 'madiun', 'mojokerto', 'pasuruan',
            'probolinggo', 'batu', 'gresik', 'sidoarjo', 'jember', 'banyuwangi', 'lumajang', 'bondowoso', 'situbondo',
            'tuban', 'bojonegoro', 'lamongan', 'nganjuk', 'jombang', 'tulungagung', 'trenggalek', 'ponorogo', 'magetan',
            'ngawi', 'pacitan', 'sampang', 'pamekasan', 'sumenep', 'bangkalan',
        ]],

        ['id' => 'id-bali', 'name' => 'Bali', 'island' => 'Bali dan Nusa Tenggara', 'feed' => 'https://bali.antaranews.com/rss/terkini.xml', 'feeds' => ['https://www.detik.com/bali/rss', 'https://bali.tribunnews.com/rss'], 'keywords' => [
            'bali', 'denpasar', 'badung', 'kuta', 'ubud', 'gianyar', 'tabanan', 'karangasem', 'buleleng', 'singaraja',
            'jembrana', 'klungkung', 'bangli', 'sanur', 'nusa dua', 'canggu',
        ]],
        ['id' => 'id-nusa-tenggara-barat', 'name' => 'Nusa Tenggara Barat', 'island' => 'Bali dan Nusa Tenggara', 'feed' => 'https://mataram.antaranews.com/rss/terkini.xml', 'feeds' => ['https://www.detik.com/bali/rss', 'https://lombok.tribunnews.com/rss'], 'keywords' => [
            'nusa tenggara barat', 'ntb', 'mataram', 'bima', 'lombok', 'sumbawa', 'dompu', 'praya', 'selong',
        ]],
        ['id' => 'id-nusa-tenggara-timur', 'name' => 'Nusa Tenggara Timur', 'island' => 'Bali dan Nusa Tenggara', 'feed' => 'https://kupang.antaranews.com/rss/terkini.xml', 'feeds' => ['https://www.detik.com/bali/rss', 'https://kupang.tribunnews.com/rss'], 'keywords' => [
            'nusa tenggara timur', 'ntt', 'kupang', 'maumere', 'ende', 'larantuka', 'ruteng', 'bajawa', 'waingapu',
            'kefamenanu', 'atambua', 'kalabahi', 'labuan bajo', 'flores', 'sumba', 'timor', 'rote',
        ]],

        ['id' => 'id-kalimantan-barat', 'name' => 'Kalimantan Barat', 'island' => 'Kalimantan', 'feed' => 'https://kalbar.antaranews.com/rss/terkini.xml', 'feeds' => ['https://www.detik.com/kalimantan/rss', 'https://pontianak.tribunnews.com/rss'], 'keywords' => [
            'kalimantan barat', 'kalbar', 'pontianak', 'singkawang', 'sintang', 'ketapang', 'sambas', 'bengkayang',
            'landak', 'ngabang', 'putussibau', 'kapuas hulu', 'sekadau', 'mempawah', 'kubu raya',
        ]],
        ['id' => 'id-kalimantan-tengah', 'name' => 'Kalimantan Tengah', 'island' => 'Kalimantan', 'feed' => 'https://kalteng.antaranews.com/rss/terkini.xml', 'feeds' => ['https://www.detik.com/kalimantan/rss', 'https://kalteng.tribunnews.com/rss'], 'keywords' => [
            'kalimantan tengah', 'kalteng', 'palangkaraya', 'palangka raya', 'sampit', 'pangkalan bun', 'kotawaringin',
            'kuala kapuas', 'buntok', 'muara teweh', 'kasongan', 'barito',
        ]],
        ['id' => 'id-kalimantan-selatan', 'name' => 'Kalimantan Selatan', 'island' => 'Kalimantan', 'feed' => 'https://kalsel.antaranews.com/rss/terkini.xml', 'feeds' => ['https://www.detik.com/kalimantan/rss', 'https://banjarmasin.tribunnews.com/rss'], 'keywords' => [
            'kalimantan selatan', 'kalsel', 'banjarmasin', 'banjarbaru', 'martapura', 'batola', 'barito kuala',
            'marabahan', 'tanah laut', 'pelaihari', 'tanah bumbu', 'batulicin', 'kotabaru', 'tabalong', 'tanjung',
            'hulu sungai', 'kandangan', 'barabai', 'rantau', 'tapin', 'kusan', 'satui', 'pagatan',
        ]],
        ['id' => 'id-kalimantan-timur', 'name' => 'Kalimantan Timur', 'island' => 'Kalimantan', 'feed' => 'https://kaltim.antaranews.com/rss/terkini.xml', 'feeds' => ['https://www.detik.com/kalimantan/rss', 'https://kaltim.tribunnews.com/rss'], 'keywords' => [
            'kalimantan timur', 'kaltim', 'samarinda', 'balikpapan', 'bontang', 'nusantara', 'ikn', 'tenggarong',
            'kutai', 'berau', 'tanjung redeb', 'sangatta', 'bengalon', 'paser', 'tanah grogot', 'penajam', 'sendawar',
            'malinau', 'tarakan',
        ]],
        ['id' => 'id-kalimantan-utara', 'name' => 'Kalimantan Utara', 'island' => 'Kalimantan', 'feed' => 'https://kaltara.antaranews.com/rss/terkini.xml', 'feeds' => ['https://www.detik.com/kalimantan/rss', 'https://kaltara.tribunnews.com/rss'], 'keywords' => [
            'kalimantan utara', 'kaltara', 'tarakan', 'tanjung selor', 'bulungan', 'malinau', 'nunukan', 'tana tidung',
            'sebatik',
        ]],

        ['id' => 'id-sulawesi-utara', 'name' => 'Sulawesi Utara', 'island' => 'Sulawesi', 'feed' => 'https://manado.antaranews.com/rss/terkini.xml', 'feeds' => ['https://manado.tribunnews.com/rss'], 'keywords' => [
            'sulawesi utara', 'sulut', 'manado', 'bitung', 'tomohon', 'kotamobagu', 'minahasa', 'tondano', 'bunaken',
            'sangihe', 'talaud', 'bolaang', 'boltim', 'bolsel', 'bolmong',
        ]],
        ['id' => 'id-gorontalo', 'name' => 'Gorontalo', 'island' => 'Sulawesi', 'feed' => 'https://gorontalo.antaranews.com/rss/terkini.xml', 'feeds' => ['https://gorontalo.tribunnews.com/rss'], 'keywords' => [
            'gorontalo', 'limboto', 'marisa', 'bone bolango', 'boalemo', 'tilamuta', 'pohuwato', 'kwandang',
        ]],
        ['id' => 'id-sulawesi-tengah', 'name' => 'Sulawesi Tengah', 'island' => 'Sulawesi', 'feed' => 'https://sulteng.antaranews.com/rss/terkini.xml', 'feeds' => ['https://palu.tribunnews.com/rss'], 'keywords' => [
            'sulawesi tengah', 'sulteng', 'palu', 'donggala', 'poso', 'luwuk', 'banggai', 'ampana', 'toli toli', 'buol',
            'parigi', 'sigi', 'morowali', 'moutong',
        ]],
        ['id' => 'id-sulawesi-barat', 'name' => 'Sulawesi Barat', 'island' => 'Sulawesi', 'feeds' => ['https://www.detik.com/sulsel/rss', 'https://sulbar.tribunnews.com/rss'], 'keywords' => [
            'sulawesi barat', 'sulbar', 'mamuju', 'majene', 'polewali', 'mamasa', 'pasangkayu',
        ]],
        ['id' => 'id-sulawesi-selatan', 'name' => 'Sulawesi Selatan', 'island' => 'Sulawesi', 'feed' => 'https://makassar.antaranews.com/rss/terkini.xml', 'feeds' => ['https://www.detik.com/sulsel/rss', 'https://makassar.tribunnews.com/rss'], 'keywords' => [
            'sulawesi selatan', 'sulsel', 'makassar', 'parepare', 'palopo', 'gowa', 'sungguminasa', 'takalar', 'jeneponto',
            'bantaeng', 'bulukumba', 'sinjai', 'bone', 'watampone', 'maros', 'pangkep', 'barru', 'soppeng', 'wajo',
            'sengkang', 'sidrap', 'pinrang', 'enrekang', 'luwu', 'masamba', 'toraja', 'makale', 'selayar',
        ]],
        ['id' => 'id-sulawesi-tenggara', 'name' => 'Sulawesi Tenggara', 'island' => 'Sulawesi', 'feed' => 'https://sultra.antaranews.com/rss/terkini.xml', 'feeds' => ['https://sultra.tribunnews.com/rss'], 'keywords' => [
            'sulawesi tenggara', 'sultra', 'kendari', 'baubau', 'bau bau', 'kolaka', 'bombana', 'roke', 'muna', 'raha',
            'buton', 'konut', 'konkep', 'wakatobi', 'konawe',
        ]],

        ['id' => 'id-maluku', 'name' => 'Maluku', 'island' => 'Maluku', 'feed' => 'https://ambon.antaranews.com/rss/terkini.xml', 'feeds' => ['https://ambon.tribunnews.com/rss'], 'keywords' => [
            'maluku', 'ambon', 'tual', 'masohi', 'namlea', 'saumlaki', 'dobo', 'buru', 'seram', 'aru', 'tanimbar',
            'maluku tengah', 'maluku tenggara',
        ]],
        ['id' => 'id-maluku-utara', 'name' => 'Maluku Utara', 'island' => 'Maluku', 'feeds' => ['https://ternate.tribunnews.com/rss'], 'keywords' => [
            'maluku utara', 'malut', 'ternate', 'sofifi', 'tidore', 'tobelo', 'sanana', 'labuha', 'halmahera', 'morotai',
        ]],

        // The six Papuan provinces split in 2022. Antara desks exist for three of them; the rest
        // match on their own names and main towns.
        ['id' => 'id-papua', 'name' => 'Papua', 'island' => 'Papua', 'feed' => 'https://papua.antaranews.com/rss/terkini.xml', 'feeds' => ['https://papua.tribunnews.com/rss'], 'keywords' => [
            'papua', 'jayapura', 'biak', 'serui', 'sarmi', 'waropen', 'keerom', 'supiori', 'yapen',
        ]],
        ['id' => 'id-papua-barat', 'name' => 'Papua Barat', 'island' => 'Papua', 'feed' => 'https://papuabarat.antaranews.com/rss/terkini.xml', 'feeds' => ['https://papuabarat.tribunnews.com/rss'], 'keywords' => [
            'papua barat', 'manokwari', 'kaimana', 'teluk bintuni', 'bintuni', 'teluk wondama', 'rasiei', 'fakfak',
        ]],
        ['id' => 'id-papua-barat-daya', 'name' => 'Papua Barat Daya', 'island' => 'Papua', 'feeds' => ['https://sorong.tribunnews.com/rss'], 'keywords' => [
            'papua barat daya', 'sorong', 'misool', 'raja ampat', 'waisai', 'salawati', 'maybrat', 'kumurkek',
        ]],
        ['id' => 'id-papua-tengah', 'name' => 'Papua Tengah', 'island' => 'Papua', 'feed' => 'https://papuatengah.antaranews.com/rss/terkini.xml', 'feeds' => ['https://papua.tribunnews.com/rss'], 'keywords' => [
            'papua tengah', 'nabire', 'timika', 'mimika', 'enarotali', 'paniai', 'dogiyai', 'deiyai', 'intan jaya', 'sugapa',
        ]],
        ['id' => 'id-papua-pegunungan', 'name' => 'Papua Pegunungan', 'island' => 'Papua', 'feeds' => ['https://papua.tribunnews.com/rss'], 'keywords' => [
            'papua pegunungan', 'jayawijaya', 'wamena', 'tolikara', 'karubaga', 'yahukimo', 'dekai', 'yalimo', 'mamberamo',
        ]],
        ['id' => 'id-papua-selatan', 'name' => 'Papua Selatan', 'island' => 'Papua', 'feeds' => ['https://papua.tribunnews.com/rss'], 'keywords' => [
            'papua selatan', 'merauke', 'boven digoel', 'tanah merah', 'mappi', 'kepi', 'asmat', 'agats',
        ]],
    ],

];
