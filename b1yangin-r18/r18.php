<?php
/**
 * B1: revision round 8 Dec 2026 (Meral Ünür e-mail of 3 Dec).
 * Category specification tables from the client's final document, careers form behind a button,
 * straight image frames, 2027 calendar photos, fair logos.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* New media ids (uploaded 8 Dec 2026). */
function b1r18_media() {
	return array(
		'filo'       => 761,
		'su'         => 762,
		'l32'        => 763,
		'hazmat'     => 764,
		'x4'         => 765,
		'urban'      => 766,
		'urban_lad'  => 767,
		'ind8'       => 768,
		'riv_light'  => 769,
		'municipal'  => 770,
		'pickup'     => 771,
		'tanker'     => 772,
		'rescue'     => 773,
		'interschutz'=> 774,
		'intersec'   => 775,
		'tanker_man' => 779,
		'tanker_rear'=> 780,
	);
}

function b1r18_data() {
	return array(
		'riv' => array(
			'en' => array(
				array(
					'title' => 'Light-Duty Rapid Intervention Vehicles',
					'rows' => array(
						array( 'Chassis Options', 'Iveco Daily, Mercedes-Benz Sprinter or equivalent' ),
						array( 'Drive Configuration', '4x2 / 4x4' ),
						array( 'GVW', '3,500–7,200 kg' ),
						array( 'Payload', 'Up to 3,000 kg' ),
						array( 'Engine Power', '150–205 HP' ),
						array( 'Cab Configuration', 'Single or double cab' ),
						array( 'Superstructure', 'Non-welded modular aluminium sigma profiles' ),
						array( 'Tank Materials', 'Stainless Steel, GRP or PP' ),
						array( 'Water Tank', 'Up to 1,000 L' ),
						array( 'Foam Tank', 'Up to 100 L' ),
						array( 'Firefighting Pump', 'High-pressure system, 42 L/min at 100 bar' ),
						array( 'Foam Proportioning', 'Adjustable, 0–6%' ),
						array( 'Hose Reel', 'Manual, up to 50 m' ),
					),
				),
				array(
					'title' => 'Pickup-Based Rapid Intervention Vehicles',
					'rows' => array(
						array( 'Chassis Options', 'Isuzu D-MAX, Toyota Hilux or equivalent' ),
						array( 'Drive Configuration', '4x2 / 4x4' ),
						array( 'GVW', '2,000–3,500 kg' ),
						array( 'Payload', 'Up to 1,000 kg' ),
						array( 'Engine Power', '150–205 HP' ),
						array( 'Cab Configuration', 'Single or double cab' ),
						array( 'Superstructure', 'Modular aluminium profile construction' ),
						array( 'Tank Materials', 'Stainless Steel' ),
						array( 'Water Tank', 'Up to 300 L' ),
						array( 'Foam Tank', 'Up to 40 L' ),
						array( 'Firefighting Pump', 'High-pressure system, 42 L/min at 100 bar' ),
						array( 'Foam Proportioning', 'Adjustable, 0–6%' ),
						array( 'Hose Reel', 'Manual, up to 50 m' ),
					),
				),
			),
			'tr' => array(
				array(
					'title' => 'Hafif Hizmet Tipi Hızlı Müdahale Araçları',
					'rows' => array(
						array( 'Şasi Seçenekleri', 'Iveco Daily, Mercedes-Benz Sprinter veya eşdeğeri' ),
						array( 'Sürüş Yapılandırması', '4x2 / 4x4' ),
						array( 'Azami Yüklü Ağırlık (GVW)', '3.500–7.200 kg' ),
						array( 'Yük Kapasitesi', '3.000 kg’a kadar' ),
						array( 'Motor Gücü', '150–205 HP' ),
						array( 'Kabin Yapılandırması', 'Tek veya çift kabin' ),
						array( 'Üstyapı', 'Kaynak gerektirmeyen modüler alüminyum sigma profiller' ),
						array( 'Tank Malzemeleri', 'Paslanmaz çelik, CTP (GRP) veya polipropilen (PP)' ),
						array( 'Su Tankı', '1.000 litreye kadar' ),
						array( 'Köpük Tankı', '100 litreye kadar' ),
						array( 'Yangın Söndürme Pompası', 'Yüksek basınçlı sistem, 100 bar basınçta 42 L/dak' ),
						array( 'Köpük Karıştırma', 'Ayarlanabilir, %0–6' ),
						array( 'Hortum Makarası', 'Manuel, 50 metreye kadar' ),
					),
				),
				array(
					'title' => 'Pickup Tabanlı Hızlı Müdahale Araçları',
					'rows' => array(
						array( 'Şasi Seçenekleri', 'Isuzu D-MAX, Toyota Hilux veya eşdeğeri' ),
						array( 'Sürüş Yapılandırması', '4x2 / 4x4' ),
						array( 'Azami Yüklü Ağırlık (GVW)', '2.000–3.500 kg' ),
						array( 'Yük Kapasitesi', '1.000 kg\'a kadar' ),
						array( 'Motor Gücü', '150–205 HP' ),
						array( 'Kabin Yapılandırması', 'Tek veya çift kabin' ),
						array( 'Üstyapı', 'Modüler alüminyum profil yapı' ),
						array( 'Tank Malzemeleri', 'Paslanmaz çelik' ),
						array( 'Su Tankı', '300 L\'ye kadar' ),
						array( 'Köpük Tankı', '40 L\'ye kadar' ),
						array( 'Yangın Söndürme Pompası', 'Yüksek basınçlı sistem, 100 bar basınçta 42 L/dak' ),
						array( 'Köpük Karıştırma', 'Ayarlanabilir, %0–6' ),
						array( 'Hortum Makarası', 'Manuel, 50 metreye kadar' ),
					),
				),
			),
		),
		'urban' => array(
			'en' => array(
				array(
					'title' => 'Technical Specifications',
					'rows' => array(
						array( 'GVW', '18,000 kg, depending on configuration' ),
						array( 'Drive Configuration', '4x2' ),
						array( 'Engine Power', '250–360 HP' ),
						array( 'Cab Configuration', 'Single, Double or Crew cab' ),
						array( 'Superstructure', 'Aluminium sheet + bolted connection' ),
						array( 'Water & Foam Tank Materials', 'Stainless steel, GRP or PP' ),
						array( 'Water Tank Capacity', '4,000–6,000 L (standard 5,500 L option)' ),
						array( 'Foam Tank Capacity', 'Up to 500 L' ),
						array( 'Firefighting Pump', '3,000 L/min at 10 bar and 250 L/min at 40 bar' ),
						array( 'Foam Proportioning', 'Manual around-the-pump system, 3–6%' ),
						array( 'Roof Monitor', '2,400 L/min at 7 bar (Electric or Manual)' ),
						array( 'Hose Reel', 'Electric or Manual, up to 60 m' ),
					),
				),
				array(
					'title' => 'Optional Equipment',
					'rows' => array(
						array( 'Drive Configuration', '4x4' ),
						array( 'Telescopic Lighting Mast', 'Optional' ),
						array( 'Front-Mounted Winch', 'Hydraulic or electric' ),
						array( 'CAFS', 'Optional' ),
						array( 'Low-Pressure Firefighting Pump', '2,000 or 3,000 L/min at 10 bar' ),
						array( 'High-Pressure Firefighting Pump', '400 L/min at 40 bar' ),
						array( 'Roof Monitor', 'Up to 3,500 L/min at 7 bar, wired remote or joystick control' ),
						array( 'Firefighting and Rescue Equipment', 'Configurable according to operational requirements' ),
					),
				),
			),
			'tr' => array(
				array(
					'title' => 'Teknik Özellikler',
					'rows' => array(
						array( 'Brüt Araç Ağırlığı (GVW)', 'Konfigürasyona bağlı olarak 18.000 kg' ),
						array( 'Tahrik Konfigürasyonu', '4x2' ),
						array( 'Motor Gücü', '250–360 HP' ),
						array( 'Kabin Konfigürasyonu', 'Tek, Çift veya Mürettebat (Crew) kabin' ),
						array( 'Üst Yapı', 'Alüminyum sac + cıvatalı bağlantı' ),
						array( 'Su ve Köpük Tankı Malzemeleri', 'Paslanmaz çelik, CTP (GRP) veya PP' ),
						array( 'Su Tankı Kapasitesi', '4.000–6.000 L (standart 5.500 L seçeneği)' ),
						array( 'Köpük Tankı Kapasitesi', '500 L\'ye kadar' ),
						array( 'Yangın Söndürme Pompası', '10 bar\'da 3.000 L/dak ve 40 bar\'da 250 L/dak' ),
						array( 'Köpük Oranlaması', 'Pompa çevresi manuel sistem, %3–6' ),
						array( 'Çatı Monitörü', '7 bar\'da 2.400 L/dak (Elektrikli veya Manuel)' ),
						array( 'Hortum Makarası', 'Elektrikli veya Manuel, 60 m\'ye kadar' ),
					),
				),
				array(
					'title' => 'Opsiyonel Ekipmanlar',
					'rows' => array(
						array( 'Tahrik Konfigürasyonu', '4x4' ),
						array( 'Teleskopik Aydınlatma Direği', 'İsteğe bağlı' ),
						array( 'Öne Monteli Vinç', 'Hidrolik veya elektrikli' ),
						array( 'CAFS', 'İsteğe bağlı' ),
						array( 'Düşük Basınçlı Pompa', '10 bar basınçta 2.000 veya 3.000 L/dak' ),
						array( 'Yüksek Basınçlı Pompa', '40 bar basınçta 400 L/dak' ),
						array( 'Çatı Monitörü', '7 bar basınçta 3.500 L/dak\'ya kadar; kablolu uzaktan kumanda veya joystick kontrolü' ),
						array( 'Yangın ve Kurtarma Ekipmanları', 'Operasyonel gereksinimlere göre yapılandırılabilir' ),
					),
				),
			),
		),
		'aerial' => array(
			'en' => array(
				array(
					'title' => 'Technical Specifications',
					'rows' => array(
						array( 'GVW', '18,000–33,000 kg, depending on configuration' ),
						array( 'Drive Configuration', '4x2 / 6x2 / 6x4' ),
						array( 'Engine Power', '280–400 HP' ),
						array( 'Cab Configuration', 'Single cab' ),
						array( 'Rescue Height', '18–32 m' ),
						array( 'Cage Capacity', '400 kg' ),
						array( 'Outriggers', 'H-type outriggers' ),
						array( 'Firefighting Pump', '3,000 L/min at 10 bar' ),
						array( 'Platform Controls', 'From cage and main control panel' ),
						array( 'Water & Foam Tank Materials', 'Stainless steel' ),
						array( 'Pipeline', 'Aluminium telescopic pipeline' ),
						array( 'Water Tank Capacity', '4×2 – Up to 1,000 L<br>6×2 / 6×4 – Up to 3,000 L<br>(Depending on chassis configuration and permissible GVW)' ),
						array( 'Foam Tank Capacity', 'Depending on vehicle configuration' ),
						array( 'Cage Monitor', 'Electric, up to 2,000 L/min at 7 bar' ),
					),
				),
				array(
					'title' => 'Optional Equipment',
					'rows' => array(
						array( 'Water & Foam Tank Materials', 'PP or GRP' ),
						array( 'Firefighting Pump', '4,000 L/min at 10 bar' ),
						array( 'Cage Capacity', 'Up to 500 kg' ),
						array( 'Cage Monitor', 'Electric, up to 2,400 L/min at 7 bar' ),
					),
				),
			),
			'tr' => array(
				array(
					'title' => 'Teknik Özellikler',
					'rows' => array(
						array( 'Brüt Araç Ağırlığı (GVW)', 'Konfigürasyona bağlı olarak 18.000–33.000 kg' ),
						array( 'Tahrik Konfigürasyonu', '4x2 / 6x2 / 6x4' ),
						array( 'Motor Gücü', '280–400 HP' ),
						array( 'Kabin Konfigürasyonu', 'Tek kabin' ),
						array( 'Kurtarma Yüksekliği', '18–32 m' ),
						array( 'Sepet Kapasitesi', '400 kg' ),
						array( 'Destek Ayakları', 'H tipi destek ayakları' ),
						array( 'Yangın Söndürme Pompası', '10 bar basınçta 3.000 L/dak' ),
						array( 'Platform Kontrolleri', 'Sepetten ve ana kontrol panelinden' ),
						array( 'Su ve Köpük Tankı Malzemeleri', 'Paslanmaz çelik' ),
						array( 'Boru Hattı', 'Alüminyum teleskopik boru hattı' ),
						array( 'Su Tankı Kapasitesi', '4×2 – 1.000 L’ye kadar<br>6×2 / 6×4 – 3.000 L’ye kadar<br>(Şasi konfigürasyonuna ve izin verilen azami ağırlığa bağlı olarak)' ),
						array( 'Köpük Tankı Kapasitesi', 'Araç konfigürasyonuna bağlı olarak' ),
						array( 'Sepet Monitörü', 'Elektrikli, 7 bar basınçta 2.000 L/dak’ya kadar' ),
					),
				),
				array(
					'title' => 'Opsiyonel Ekipmanlar',
					'rows' => array(
						array( 'Su ve Köpük Tankı Malzemeleri', 'PP (Polipropilen) veya CTP (GRP)' ),
						array( 'Yangın Söndürme Pompası', '10 bar basınçta 4.000 L/dak' ),
						array( 'Sepet Kapasitesi', '500 kg\'a kadar' ),
						array( 'Sepet Monitörü', 'Elektrikli, 7 bar basınçta 2.400 L/dak’ya kadar' ),
					),
				),
			),
		),
		'tankers' => array(
			'en' => array(
				array(
					'title' => 'Technical Specifications',
					'rows' => array(
						array( 'GVW', 'Up to 33,000+ kg, depending on configuration' ),
						array( 'Drive Configuration', '4x2 / 6x2 / 6x4 / 8x4' ),
						array( 'Engine Power', 'Up to 540 HP' ),
						array( 'Water Tank Capacity', 'Up to 20,000 L' ),
						array( 'Foam Tank Capacity', 'Up to 2,000 L' ),
						array( 'Firefighting Pump', '3,000 or 4,000 L/min at 10 bar' ),
						array( 'Foam Proportioning', 'Adjustable, 3–6% (manual or automatic)' ),
						array( 'Roof Monitor', 'Up to 3,500 L/min at 7 bar (Manual or Electrical)' ),
						array( 'Tank Materials', 'Stainless steel' ),
						array( 'Superstructure', 'Modular aluminium construction with equipment compartments' ),
						array( 'Hose Reel', 'Manual or electric, up to 60 m' ),
					),
				),
				array(
					'title' => 'Optional Equipment',
					'rows' => array(
						array( 'Roof Monitor', 'Electric, manual or joystick control' ),
						array( 'Front-Mounted Winch', 'Hydraulic or electric' ),
						array( 'Telescopic Lighting Mast', 'Optional' ),
						array( 'CAFS', 'Compressed air foam system (optional)' ),
						array( 'Pump Options', '1,500–6,000 L/min (up to 10,000 L/min) at 10 bar' ),
						array( 'Tank Materials', 'Stainless steel or GRP' ),
						array( 'Equipment Storage', 'Configurable compartment layout and additional firefighting equipment (e.g. hose reels, hoses, nozzles, branchpipes, tools)' ),
					),
				),
			),
			'tr' => array(
				array(
					'title' => 'Teknik Özellikler',
					'rows' => array(
						array( 'Brüt Araç Ağırlığı (GVW)', 'Konfigürasyona bağlı olarak 33.000+ kg\'a kadar' ),
						array( 'Sürüş Yapılandırması', '4x2 / 6x2 / 6x4 / 8x4' ),
						array( 'Motor Gücü', '540 HP’ye kadar' ),
						array( 'Su Deposu Kapasitesi', '20.000 L\'ye kadar' ),
						array( 'Köpük Tankı Kapasitesi', '2.000 L\'ye kadar' ),
						array( 'Yangın Söndürme Pompası', '10 bar basınçta 3.000 veya 4.000 L/dak' ),
						array( 'Köpük Oranlama', 'Ayarlanabilir, %3–6 (manuel veya otomatik)' ),
						array( 'Çatı Monitörü', '7 bar basınçta 3.500 L/dak\'ya kadar (Manuel veya Elektrikli)' ),
						array( 'Tank Malzemeleri', 'Paslanmaz çelik' ),
						array( 'Üstyapı', 'Ekipman bölmelerine sahip modüler alüminyum yapı' ),
						array( 'Hortum Makarası', 'Manuel veya elektrikli, 60 m\'ye kadar' ),
					),
				),
				array(
					'title' => 'Opsiyonel Ekipmanlar',
					'rows' => array(
						array( 'Çatı Monitörü', 'Elektrikli, manuel veya joystick kontrolü' ),
						array( 'Öne Monte Vinç', 'Hidrolik veya elektrikli' ),
						array( 'Teleskopik Aydınlatma Direği', 'İsteğe bağlı' ),
						array( 'CAFS (Basınçlı Hava Köpük Sistemi)', 'Basınçlı hava köpük sistemi (isteğe bağlı)' ),
						array( 'Pompa Seçenekleri', '10 bar basınçta 1.500–6.000 L/dak (10.000 L/dak\'ya kadar)' ),
						array( 'Tank Malzemeleri', 'Paslanmaz çelik veya CTP (GRP)' ),
						array( 'Ekipman Depolama', 'Yapılandırılabilir bölme düzeni ve ilave yangın söndürme ekipmanları (ör. hortum makaraları, hortumlar, lanslar, nozullar, aletler)' ),
					),
				),
			),
		),
		'industrial' => array(
			'en' => array(
				array( 'Industrial Vehicles – Overview', 'Light Duty Industrial', 'Medium Duty Industrial', 'Heavy Duty Industrial', 'Hazmat Vehicles' ),
				array( 'GVW', 'Up to 15,000 kg', '15,000–26,000 kg', '26,000–33,000+ kg', '18,000–33,000+ kg' ),
				array( 'Drive Configuration', '4x2', '4x2 / 6x2', '6x2 / 6x4 / 8x4', '4x2 / 6x2 / 6x4 / 8x4' ),
				array( 'Cab Configuration', 'Single, Double or Crew cab', 'Single, Double or Crew cab', 'Single, Double or Crew cab', 'Single, Double or Crew cab' ),
				array( 'Tank Materials', 'Stainless steel, GRP or PP', 'Stainless steel, GRP or PP', 'Stainless steel or GRP', 'Stainless steel or GRP' ),
				array( 'Water Tank Capacity', 'Up to 3,000 L', '3,000–8,000 L', '8,000–20,000+ L', '2,000–8,000 L (optional)' ),
				array( 'Foam Tank Capacity', 'Up to 300 L', '300–1,000 L', '1,000–2,000 L', '300–1,000 L (optional)' ),
				array( 'Firefighting Pump', 'Up to 2,000 L/min at 10 bar', '2,000–8,000 L/min at 10 bar', '3,000–10,000 L/min at 10 bar', '2,000–4,000 L/min at 10 bar' ),
				array( 'Hose Reel', 'Up to 60 m', 'Up to 60 m', 'Up to 60 m', 'Up to 60 m' ),
				array( 'Application', 'Local industrial & utility sites', 'Industrial plants & warehouses', 'Large industrial & refinery sites', 'Hazardous material response (CBRN / chemical / industrial)' ),
			),
			'tr' => array(
				array( 'Endüstriyel Araçlar – Genel Bakış', 'Hafif Hizmet Endüstriyel', 'Orta Hizmet Endüstriyel', 'Ağır Hizmet Endüstriyel', 'Tehlikeli Madde (Hazmat)' ),
				array( 'Brüt Araç Ağırlığı (GVW)', '15.000 kg\'a kadar', '15.000–26.000 kg', '26.000–33.000+ kg', '18.000–33.000+ kg' ),
				array( 'Tahrik Konfigürasyonu', '4x2', '4x2 / 6x2', '6x2 / 6x4 / 8x4', '4x2 / 6x2 / 6x4 / 8x4' ),
				array( 'Kabin Konfigürasyonu', 'Tek, Çift veya Crew kabin', 'Tek, Çift veya Crew kabin', 'Tek, Çift veya Crew kabin', 'Tek, Çift veya Crew kabin' ),
				array( 'Tank Malzemeleri', 'Paslanmaz çelik, CTP (GRP) veya PP', 'Paslanmaz çelik, CTP (GRP) veya PP', 'Paslanmaz çelik veya CTP (GRP)', 'Paslanmaz çelik veya CTP (GRP)' ),
				array( 'Su Tankı Kapasitesi', '3.000 L\'ye kadar', '3.000–8.000 L', '8.000–20.000+ L', '2.000–8.000 L (isteğe bağlı)' ),
				array( 'Köpük Tankı Kapasitesi', '300 L\'ye kadar', '300–1.000 L', '1.000–2.000 L', '300–1.000 L (isteğe bağlı)' ),
				array( 'Yangın Söndürme Pompası', '10 bar basınçta 2.000 L/dak\'ya kadar', '10 bar basınçta 2.000–8.000 L/dak', '10 bar\'da 3.000–10.000 L/dak', '10 bar basınçta 2.000–4.000 L/dak' ),
				array( 'Hortum Makarası', '60 m\'ye kadar', '60 m\'ye kadar', '60 m\'ye kadar', '60 m\'ye kadar' ),
				array( 'Uygulama', 'Yerel endüstriyel ve hizmet sahaları', 'Endüstriyel tesisler ve depolar', 'Büyük sanayi ve rafineri tesisleri', 'Tehlikeli madde müdahalesi (KBRN / kimyasal / endüstriyel)' ),
			),
		),
		'components' => array(
			'en' => array(
				array( 'Specification', 'Stratus', 'Stratus PB', 'Hose Reel Systems' ),
				array( 'Key Features', 'Compact electrical monitor for various environments. Easy to use and highly versatile.', 'Portable firefighting monitor with auto-scan, remote control and wide movement range.', 'Compact, durable hose reel system for reliable and long service life.' ),
				array( 'Drive', 'Electric motor 12 V, 24 V (optional manual)', 'Electric mains driven (24 V)', 'Manual or electric drive systems (optional)' ),
				array( 'Max. Flow Rate', 'Up to 3,000 L/min at 10 bar', 'Up to 3,000 L/min at 10 bar', 'Up to 400 L/min (dependent on hose size)' ),
				array( 'Max. Pressure', '16 bar', '16 bar', '55 bar' ),
				array( 'Inlet', '2 ½" NPT, 2 ½" BSPT, DN 80 flange', 'DN80 / 2 ½" connections', '¾", 1", 1 ¼" (NPT / BSP)' ),
				array( 'Outlet', '2 ½" NPT, 2 ½" BSPT', '-', '-' ),
				array( 'Vertical Range', '-15° to +75° (adjustable)', '5° – 60°', '-' ),
				array( 'Horizontal Range', '320° max.', '±135°', '-' ),
				array( 'Nozzle Type', 'Linear actuator, straight jet/stream and wide-angle fog', 'Programmable auto-scan (teach & repeat)', '-' ),
				array( 'Water Discharge Time', '-', 'Up to 5 hours', '-' ),
				array( 'Hose Diameter', '-', '-', '19–32 mm (¾" – 1 ¼")' ),
				array( 'Hose Length', '-', '-', 'Up to 60 m' ),
				array( 'Material / Finish', 'Aluminium / hard anodized', 'Aluminium (hard anodized)', 'Galvanized steel / epoxy coated' ),
				array( 'Options', 'Camera, controller, position indicator; projector, foam barrel', 'Remote control (up to 300 m), folding mounting legs, quick battery replacement', 'Band brake system (spring loaded), horizontal / vertical installation, adjustable rewind, roller guide' ),
			),
			'tr' => array(
				array( 'Teknik Özellik', 'Stratus', 'Stratus PB', 'Hortum Makarası Sistemleri' ),
				array( 'Temel Özellikler', 'Çeşitli ortamlar için kompakt elektrikli monitör. Kullanımı kolay ve son derece çok yönlüdür.', 'Otomatik tarama özellikli, uzaktan kumandalı ve geniş hareket aralığına sahip taşınabilir yangın söndürme monitörü.', 'Güvenilir ve uzun ömürlü kullanım sunan, kompakt ve dayanıklı hortum makarası sistemi.' ),
				array( 'Tahrik', 'Elektrik motoru: 12 V, 24 V (isteğe bağlı manuel kullanım)', 'Elektrik şebekesiyle (24 V) çalışır', 'Manuel veya elektrikli tahrik sistemleri (isteğe bağlı)' ),
				array( 'Maks. Akış Hızı', '10 bar basınçta 3.000 L/dak\'ya kadar', '10 bar basınçta 3.000 L/dak\'ya kadar', '400 L/dak\'ya kadar (hortum boyutuna bağlı)' ),
				array( 'Maks. Basınç', '16 bar', '16 bar', '55 bar' ),
				array( 'Giriş', '2 ½" NPT, 2 ½" BSPT, DN 80 flanş', 'DN80 / 2 ½" bağlantılar', '¾", 1", 1 ¼" (NPT / BSP)' ),
				array( 'Çıkış', '2 ½" NPT, 2 ½" BSPT', '-', '-' ),
				array( 'Dikey Menzil', '-15° ile +75° arası (ayarlanabilir)', '5° – 60°', '-' ),
				array( 'Yatay Menzil', 'Maks. 320°', '±135°', '-' ),
				array( 'Nozul Tipi', 'Lineer aktüatör; düz su jeti ve geniş açılı sisleme', 'Programlanabilir otomatik tarama ("öğret ve tekrarla")', '-' ),
				array( 'Su Boşaltma Süresi', '-', '5 saate kadar çalışma süresi', '-' ),
				array( 'Hortum Çapı', '-', '-', '19–32 mm (¾" – 1 ¼")' ),
				array( 'Hortum Uzunluğu', '-', '-', '60 metreye kadar' ),
				array( 'Malzeme / Yüzey İşlemi', 'Alüminyum / sert eloksallı', 'Alüminyum (sert eloksallı)', 'Galvanizli çelik / epoksi kaplamalı' ),
				array( 'Seçenekler', 'Kamera, kontrol ünitesi, konum göstergesi; projektör, köpük lansı', 'Uzaktan kumanda (300 m\'ye kadar), katlanabilir ayaklar, hızlı batarya değişimi', 'Bantlı fren sistemi (yaylı), yatay/dikey montaj imkanı, ayarlanabilir geri sarma, makaralı kılavuz' ),
			),
		),
	);
}

/* Which table set each category shows; 'cols' picks columns of a comparison table. */
function b1r18_term_map() {
	return array(
		17  => array( 'riv' ),
		56  => array( 'riv' ),
		19  => array( 'urban' ),
		37  => array( 'urban' ),
		20  => array( 'aerial' ),
		51  => array( 'aerial' ),
		129 => array( 'tankers' ),
		131 => array( 'tankers' ),
		18  => array( 'industrial' ),
		46  => array( 'industrial' ),
		121 => array( 'industrial', array( 4 ) ),
		123 => array( 'industrial', array( 4 ) ),
		125 => array( 'industrial', array( 1, 2, 3 ) ),
		127 => array( 'industrial', array( 1, 2, 3 ) ),
		7   => array( 'components' ),
		61  => array( 'components' ),
	);
}

/* Calendar photos shown first in each category's photo slider, and the category hero photo. */
function b1r18_term_photos() {
	return array(
		17  => array( 'riv_light', 'rescue', 'pickup' ),
		56  => array( 'riv_light', 'rescue', 'pickup' ),
		19  => array( 'urban_lad', 'urban', 'x4', 'municipal' ),
		37  => array( 'urban_lad', 'urban', 'x4', 'municipal' ),
		20  => array( 'l32' ),
		51  => array( 'l32' ),
		18  => array( 'ind8', 'hazmat', 'x4' ),
		46  => array( 'ind8', 'hazmat', 'x4' ),
		121 => array( 'hazmat' ),
		123 => array( 'hazmat' ),
		125 => array( 'ind8', 'x4' ),
		127 => array( 'ind8', 'x4' ),
		129 => array( 'tanker_man', 'tanker_rear' ),
		131 => array( 'tanker_man', 'tanker_rear' ),
	);
}

/* Categories whose photo strip is a fixed list (client's choice, 11 Dec 2026). */
function b1r18_slide_extra( $term_id ) {
	return array();
}

function b1r18_slide_override( $term_id ) {
	if ( function_exists( 'b1p_slides' ) ) {
		$p = b1p_slides( $term_id );
		if ( is_array( $p ) ) {
			return $p;
		}
	}
	$riv  = array( 769, 773, 771, 397, 395, 398, 655, 396 );
	$urb  = array( 767, 766, 765, 770, 383, 384, 386, 892, 893, 894, 895 );
	$aer  = array( 763, 886, 792, 790, 791, 887, 888 );
	$ind  = array( 768, 764, 387, 652, 388, 783, 897, 898, 899 );
	$comp = array( 793, 794, 795, 145, 142, 144, 143, 787, 789, 788 );
	$map  = array(
		17  => $riv,
		56  => $riv,
		19  => $urb,
		37  => $urb,
		20  => $aer,
		51  => $aer,
		18  => $ind,
		46  => $ind,
		7   => $comp,
		61  => $comp,
		129 => array( 779, 780, 889, 890 ),
		131 => array( 779, 780, 889, 890 ),
	);
	return $map[ (int) $term_id ] ?? null;
}

function b1r18_first_slides( $term_id ) {
	$m   = b1r18_media();
	$out = array();
	foreach ( b1r18_term_photos()[ $term_id ] ?? array() as $k ) {
		if ( ! empty( $m[ $k ] ) ) {
			$out[] = (int) $m[ $k ];
		}
	}
	return $out;
}

/* Category hero: first calendar photo of the category. */
add_filter( 'option_b1_r16_hero', function ( $map ) {
	$map = is_array( $map ) ? $map : array();
	$m   = b1r18_media();
	foreach ( b1r18_term_photos() as $tid => $keys ) {
		if ( ! empty( $m[ $keys[0] ] ) ) {
			$map[ $tid ] = (int) $m[ $keys[0] ];
		}
	}
	return $map;
} );

function b1r18_two_col( $t ) {
	$h = '<div class="b1x-tw"><table class="b1x-t"><thead><tr><th colspan="2" scope="colgroup">' . esc_html( $t['title'] ) . '</th></tr></thead><tbody>';
	foreach ( $t['rows'] as $r ) {
		$h .= '<tr><th scope="row">' . esc_html( $r[0] ) . '</th><td>' . str_replace( '&lt;br&gt;', '<br>', esc_html( $r[1] ) ) . '</td></tr>';
	}
	return $h . '</tbody></table></div>';
}

function b1r18_compare( $rows, $cols ) {
	if ( ! $cols ) {
		$cols = range( 1, count( $rows[0] ) - 1 );
	}
	$wide = count( $cols ) > 2;
	$h    = '<div class="b1x-tw b1x-tw-cmp"><table class="b1x-t' . ( $wide ? ' b1x-t-wide' : '' ) . '"><thead><tr><th scope="col" class="b1x-c0">' . esc_html( $rows[0][0] ) . '</th>';
	foreach ( $cols as $c ) {
		$h .= '<th scope="col">' . esc_html( $rows[0][ $c ] ) . '</th>';
	}
	$h .= '</tr></thead><tbody>';
	foreach ( array_slice( $rows, 1 ) as $r ) {
		$vals = array();
		foreach ( $cols as $c ) {
			$vals[] = $r[ $c ] ?? '';
		}
		if ( ! array_filter( $vals, function ( $v ) { return '' !== $v && '-' !== $v; } ) ) {
			continue;
		}
		$h .= '<tr><th scope="row">' . esc_html( $r[0] ) . '</th>';
		foreach ( $vals as $v ) {
			$h .= '<td>' . esc_html( '' === $v ? '-' : $v ) . '</td>';
		}
		$h .= '</tr>';
	}
	return $h . '</tbody></table></div>';
}

/* Specification block of a category, or '' when the category has none. */
function b1r18_specs_html( $term_id, $tr ) {
	$map = b1r18_term_map();
	if ( empty( $map[ $term_id ] ) ) {
		return '';
	}
	$set  = $map[ $term_id ][0];
	$cols = $map[ $term_id ][1] ?? array();
	$d    = b1r18_data()[ $set ][ $tr ? 'tr' : 'en' ] ?? null;
	if ( ! $d ) {
		return '';
	}
	if ( isset( $d[0]['rows'] ) ) {
		$h = '';
		foreach ( $d as $t ) {
			$h .= b1r18_two_col( $t );
		}
		return '<div class="b1x-specs b1x-grid">' . $h . '</div>';
	}
	if ( 1 === count( $cols ) ) {
		$rows = array();
		foreach ( array_slice( $d, 1 ) as $r ) {
			if ( isset( $r[ $cols[0] ] ) && '' !== $r[ $cols[0] ] && '-' !== $r[ $cols[0] ] ) {
				$rows[] = array( $r[0], $r[ $cols[0] ] );
			}
		}
		return '<div class="b1x-specs b1x-one">' . b1r18_two_col( array( 'title' => $d[0][ $cols[0] ], 'rows' => $rows ) ) . '</div>';
	}
	return '<div class="b1x-specs">' . b1r18_compare( $d, $cols ) . '</div>';
}

/* One-off data run: term names, news logos, calendar photos in Elementor pages. Runs once. */
add_action( 'init', function () {
	if ( get_option( 'b1_r18_done' ) || wp_doing_ajax() || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
		return;
	}
	if ( ! add_option( 'b1_r18_lock', time(), '', false ) ) {
		return;
	}
	$rep = array();
	try {
		$rep = b1r18_run();
		update_option( 'b1_r18_done', time(), false );
	} catch ( \Throwable $e ) {
		$rep['fatal'] = $e->getMessage() . ' @' . $e->getLine();
		update_option( 'b1_r18_done', time(), false );
	}
	update_option( 'b1_r18_report', $rep, false );
	delete_option( 'b1_r18_lock' );
}, 120 );

function b1r18_swap( &$v, $map, &$n ) {
	if ( ! is_array( $v ) ) {
		return;
	}
	if ( isset( $v['url'] ) && is_string( $v['url'] ) && array_key_exists( 'id', $v ) ) {
		$base = wp_basename( (string) wp_parse_url( $v['url'], PHP_URL_PATH ) );
		if ( isset( $map[ $base ] ) ) {
			$v['id']  = (int) $map[ $base ];
			$v['url'] = wp_get_attachment_url( (int) $map[ $base ] );
			$n++;
			return;
		}
	}
	foreach ( $v as &$x ) {
		b1r18_swap( $x, $map, $n );
	}
	unset( $x );
}

function b1r18_run() {
	$rep = array();
	$m   = b1r18_media();

	/* Terms: "Fire Tankers" becomes "Tankers"; TR "İtfaiye Tankerleri". */
	$old = array();
	foreach ( array( 129, 131 ) as $tid ) {
		$t = get_term( $tid, 'product_category' );
		if ( $t && ! is_wp_error( $t ) ) {
			$old[ $tid ] = array( 'name' => $t->name, 'slug' => $t->slug );
		}
	}
	add_option( 'b1_r18_terms_bak', $old, '', false );
	$r = wp_update_term( 129, 'product_category', array( 'name' => 'Tankers', 'slug' => 'tankers' ) );
	$rep['term129'] = is_wp_error( $r ) ? $r->get_error_message() : 'ok';
	$r = wp_update_term( 131, 'product_category', array( 'name' => 'İtfaiye Tankerleri' ) );
	$rep['term131'] = is_wp_error( $r ) ? $r->get_error_message() : 'ok';

	/* News: fair logos as featured images (whole logo on a white canvas). */
	$thumbs = array( 181 => 'intersec', 470 => 'intersec', 182 => 'interschutz', 471 => 'interschutz' );
	$bak    = array();
	foreach ( $thumbs as $pid => $k ) {
		$bak[ $pid ] = (int) get_post_thumbnail_id( $pid );
		if ( ! empty( $m[ $k ] ) ) {
			$rep['thumb'][ $pid ] = set_post_thumbnail( $pid, (int) $m[ $k ] ) ? 'ok' : 'same';
		}
	}
	add_option( 'b1_r18_thumb_bak', $bak, '', false );

	/* Elementor pages: older vehicle photos replaced by the 2027 calendar photos. */
	$map = array(
		'riv-light-duty-2.webp'                => $m['riv_light'],
		'urban-side.webp'                      => $m['urban_lad'],
		'b1-aerial-ladder-l32.webp'            => $m['l32'],
		'industrial-side.webp'                 => $m['ind8'],
		'b1-hazmat-response-vehicle-side.webp' => $m['hazmat'],
		'b1yangin-municipal-1.jpg'             => $m['filo'],
		'b1yangin-toplu-su-atisi.jpg'          => $m['su'],
	);
	foreach ( array( 691, 692, 258, 431, 173, 458 ) as $pid ) {
		$raw = get_post_meta( $pid, '_elementor_data', true );
		$els = is_string( $raw ) ? json_decode( $raw, true ) : $raw;
		if ( ! is_array( $els ) ) {
			$rep['el'][ $pid ] = 'no data';
			continue;
		}
		$n = 0;
		b1r18_swap( $els, $map, $n );
		if ( $n ) {
			add_option( 'b1_r18_bak_' . $pid, $raw, '', false );
			if ( function_exists( 'b1r16_strip_cache' ) ) {
				b1r16_strip_cache( $els );
			}
			update_post_meta( $pid, '_elementor_data', wp_slash( wp_json_encode( $els ) ) );
			delete_post_meta( $pid, '_elementor_css' );
			delete_post_meta( $pid, '_elementor_element_cache' );
		}
		$rep['el'][ $pid ] = $n;
	}
	if ( class_exists( '\Elementor\Plugin' ) && isset( \Elementor\Plugin::$instance->files_manager ) ) {
		\Elementor\Plugin::$instance->files_manager->clear_cache();
	}
	do_action( 'litespeed_purge_all' );
	if ( function_exists( 'wp_cache_flush' ) ) {
		wp_cache_flush();
	}
	return $rep;
}

/* Front end: careers button, straight frames, fair logos. */
add_action( 'wp_head', function () {
	$m   = b1r18_media();
	$css = ''
		/* Straight frames for the photo boxes on About / Company / Mission. */
		. '.elementor-element-80ef23b,.elementor-element-555f3dd,.elementor-element-b92a80a,.elementor-element-5b3285d{border-radius:0!important}'
		. '.elementor-element-80ef23b::before,.elementor-element-b92a80a::before{-webkit-backdrop-filter:none!important;backdrop-filter:none!important;background-color:transparent!important}'
		. '.elementor-element-91197f5 img,.elementor-element-d002186 img{object-fit:cover!important}'
		/* Careers: form opens with the button. */
		. '.b1-js .elementor-element-form001:not(.b1-open) .elementor-element-careerf{display:none}'
		. '.b1-apply{display:inline-flex;align-items:center;gap:10px;margin-top:8px;padding:16px 28px;background:#ed1c24;color:#fff!important;font-family:Figtree,sans-serif;font-size:16px;font-weight:600;line-height:1;text-decoration:none;border:0;border-radius:0;cursor:pointer;transition:background .2s ease}'
		. '.b1-apply:hover,.b1-apply:focus{background:#c8141b;color:#fff}'
		. '.b1-apply svg{transition:transform .2s ease}.b1-apply:hover svg{transform:translateX(3px)}'
		. '.elementor-element-form001.b1-open .b1-apply{display:none}'
		/* Fair news: the logo is shown whole on white. */
		. '.e-loop-item.post-181 img,.e-loop-item.post-182 img,.e-loop-item.post-470 img,.e-loop-item.post-471 img{object-fit:contain!important;background:#fff}';
	if ( is_single( array( 181, 182, 470, 471 ) ) ) {
		$k   = in_array( get_queried_object_id(), array( 181, 470 ), true ) ? 'intersec' : 'interschutz';
		$url = ! empty( $m[ $k ] ) ? wp_get_attachment_image_url( (int) $m[ $k ], 'large' ) : '';
		$css .= '.elementor-element-bd7ffc2:not(.elementor-motion-effects-element-type-background),.elementor-element-bd7ffc2>.elementor-motion-effects-container>.elementor-motion-effects-layer{background-image:none!important;background-color:#1c1c1c!important}'
			. '.elementor-element-bd7ffc2::before{display:none!important}';
		if ( $url ) {
			$css .= '.elementor-element-bd7ffc2{position:relative}'
				. '.elementor-element-bd7ffc2::after{content:"";position:absolute;right:max(48px,calc((100vw - 1344px)/2));top:50%;transform:translateY(-38%);width:min(36vw,480px);aspect-ratio:16/9;background:#fff url("' . esc_url( $url ) . '") center/contain no-repeat;z-index:1;pointer-events:none}'
				. '@media(max-width:1024px){.elementor-element-bd7ffc2::after{width:min(42vw,360px)}}'
				. '@media(max-width:767px){.elementor-element-bd7ffc2::after{position:static;display:block;transform:none;width:calc(100% - 40px);margin:0 20px 28px}.elementor-element-bd7ffc2{flex-direction:column!important}}';
		}
	}
	echo '<script>document.documentElement.classList.add("b1-js");</script><style id="b1-r18">' . $css . '</style>' . "\n";
}, 101 );

add_action( 'wp_footer', function () {
	if ( ! is_page( array( 610, 611 ) ) ) {
		return;
	}
	$tr = function_exists( 'pll_current_language' ) && 'tr' === pll_current_language();
	?>
<script id="b1-r18-apply">
(function(){
var box=document.querySelector('.elementor-element-form001'),form=box&&box.querySelector('.elementor-element-careerf');if(!box||!form)return;
var a=document.createElement('a');a.href='#basvuru';a.className='b1-apply';a.setAttribute('aria-expanded','false');
a.innerHTML=<?php echo wp_json_encode( esc_html( $tr ? 'Başvur' : 'Apply now' ) ); ?>+'<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg>';
form.id='basvuru';form.parentNode.insertBefore(a,form);
function open(f){box.classList.add('b1-open');a.setAttribute('aria-expanded','true');if(f){var i=form.querySelector('select,input,textarea');if(i){i.focus({preventScroll:true});}}}
a.addEventListener('click',function(e){e.preventDefault();open(true);});
if(location.hash==='#basvuru'){open(false);}
form.addEventListener('invalid',function(){open(false);},true);
})();
</script>
	<?php
}, 99 );
