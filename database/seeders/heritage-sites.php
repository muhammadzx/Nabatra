<?php

$directory = 'https://www.doa.gov.jo/AR/ListDetails/'.rawurlencode('مواقع أثرية').'/1145/';
$worldHeritage = 'https://www.doa.gov.jo/EN/List/World_Heritage_Sites_in_Jordan';

return [
    ['Amman Citadel', 'Amman', 'Jabal Al-Qal’a, Amman', 'The hilltop preserves remains from Ammonite, Roman, Byzantine and Umayyad occupation.', 'Temple of Hercules and the Umayyad Palace', 120, 'https://doa.gov.jo/EN/ListDetails/Archeological_Sites/1157/2'],
    ['Qasr Al-Abd', 'Amman', 'Iraq Al-Amir, Wadi Al-Seer', 'A Hellenistic stone complex in the Iraq Al-Amir valley.', 'Monumental stonework and carved animals', 60, $directory.'8'],
    ['Pella', 'Irbid', 'Tabaqat Fahl, Northern Jordan Valley', 'An archaeological settlement with remains from successive periods in the Jordan Valley.', 'Ancient settlement remains and the Decapolis', 90, $directory.'12'],
    ['Beit Ras', 'Irbid', 'Beit Ras, north of Irbid', 'The modern town stands over ancient Capitolias, a city of the Decapolis.', 'Roman theater and ancient Capitolias', 60, $directory.'12'],
    ['Tell Mar Elias', 'Ajloun', 'Northwest of Ajloun', 'A hilltop archaeological site with the remains of Byzantine churches.', 'Church foundations and forested surroundings', 75, $directory.'7'],
    ['Temple of Artemis', 'Jerash', 'Archaeological City of Jerash', 'A Roman sanctuary within ancient Gerasa.', 'Temple columns and the processional approach', 60, $directory.'15'],
    ['Al-Maghtas', 'Balqa', 'Bethany Beyond the Jordan, Jordan Valley', 'A World Heritage Site preserving archaeological evidence of pilgrimage and baptism traditions.', 'Roman and Byzantine churches and baptism pools', 120, $worldHeritage],
    ['As-Salt Heritage District', 'Balqa', 'Historic centre of As-Salt', 'The historic hillside city preserves the urban fabric of a trading centre and its traditions of hospitality.', 'Historic limestone buildings and pedestrian streets', 120, $worldHeritage],
    ['Qusair Amra', 'Zarqa', 'Eastern desert, near Azraq', 'An Umayyad desert complex with a bathhouse and surviving wall paintings.', 'Umayyad frescoes and the bathhouse', 60, $worldHeritage],
    ['Qasr Kharana', 'Zarqa', 'Eastern desert, along the Azraq road', 'An early Islamic desert building with a central courtyard and a distinctive square plan.', 'Desert architecture and courtyard', 60, 'https://doa.gov.jo/Ar/Modules/PhotoGallery'],
    ['Umm Al-Jimal', 'Mafraq', 'Umm Al-Jimal, east of Mafraq', 'A World Heritage settlement known for its basalt architecture and settlement remains.', 'Basalt houses, churches and water systems', 120, $worldHeritage],
    ['Rihab Archaeological Site', 'Mafraq', 'Rihab, west of Mafraq', 'An archaeological village on the Jerash–Mafraq route with historic church remains.', 'Church archaeology and settlement remains', 60, 'https://publication.doa.gov.jo/uploads/publications/124/ADAJ_1980_24-153-156.pdf'],
    ['Umm Ar-Rasas', 'Madaba', 'Umm Ar-Rasas archaeological park', 'A former military settlement with remains from the Roman, Byzantine and early Islamic periods.', 'Saint Stephen’s church mosaics', 90, $worldHeritage],
    ['Madaba Archaeological Hill', 'Madaba', 'Historic centre of Madaba', 'The archaeological mound beneath the historic centre records successive periods of settlement.', 'Historic townscape and long settlement history', 75, $directory.'9'],
    ['Al-Sela', 'Tafilah', 'Al-Sela village, southwest of Tafilah', 'A steep rock plateau with archaeological remains including waterworks and defensive features.', 'Rock-cut approaches and ancient water infrastructure', 120, $directory.'14'],
    ['Busayra', 'Tafilah', 'Busayra district', 'The site preserves remains from the Iron Age and later periods in southern Jordan.', 'Edomite-era remains and later churches', 90, $directory.'14'],
    ['Mu’tah Heritage Site', 'Karak', 'Mu’tah, south of Karak', 'A heritage landscape associated with the Battle of Mu’tah.', 'Early Islamic historical associations', 60, 'https://www.doa.gov.jo/Ar/List/'.rawurlencode('مواقع التراث الإسلامي في الأردن')],
    ['Shobak Castle', 'Ma’an', 'Shobak district', 'A hilltop castle with Crusader and later Islamic-period structures.', 'Fortifications, inscriptions and hilltop views', 90, $directory.'10'],
    ['Aqaba Castle', 'Aqaba', 'Aqaba waterfront', 'A coastal fort whose surviving structure and inscriptions reflect successive phases of use.', 'Defensive walls and historic Aqaba waterfront', 60, $directory.'5'],
    ['Tell Al-Khalifa', 'Aqaba', 'Northwest of Aqaba', 'Excavations identified Iron Age settlement phases and mudbrick architectural remains.', 'Iron Age settlement archaeology', 60, $directory.'5'],
];
