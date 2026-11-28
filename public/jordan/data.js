const place = (id, name, governorate, category, tagline, description, history, famous_for, entry_fee, hours, duration, coordinates, image = '') => ({
    id, name, governorate, category, category_id: category.toLowerCase(), tagline, description, history, famous_for, entry_fee, hours,
    recommended_duration: duration, latitude: coordinates[0], longitude: coordinates[1], image, is_active: true,
});

export const destinations = [
    place('petra', 'Petra', 'Ma’an', 'History', 'The rose-red city', 'Walk through the Siq to see Petra’s sandstone façades and explore trails across the ancient city.', 'Petra was a major trading city and a capital of the Nabataean kingdom.', 'The Siq, Treasury and Monastery', 50, 'Typically 06:00–18:00 in summer; seasonal hours vary.', 420, [30.3285, 35.4444], 'hero.webp'),
    place('wadi-rum', 'Wadi Rum', 'Aqaba', 'Adventure', 'Beyond the horizon', 'Cross broad sand valleys between sandstone mountains and spend a night under desert skies.', 'Rock inscriptions and archaeological remains document thousands of years of human activity.', 'Khazali Canyon, sandstone bridges and desert camps', 5, 'Visitor center hours vary by season. Overnight visits require a camp booking.', 360, [29.5747, 35.4214], 'rum.webp'),
    place('dead-sea', 'Dead Sea', 'Balqa', 'Nature', 'A natural sanctuary', 'Float in dense mineral-rich water and watch sunset from the eastern shore.', 'The shores and the wider Jordan Rift Valley have long connected routes through the region.', 'Salt formations, public beaches and mineral mud', 0, 'Access hours and admission vary by beach.', 180, [31.713, 35.586], 'sea.webp'),
    place('jerash', 'Jerash', 'Jerash', 'History', 'Streets of an ancient city', 'Follow the colonnaded Cardo from the Oval Plaza to the temples and theaters.', 'Ancient Gerasa flourished as a Roman city and continued to develop through later periods.', 'Hadrian’s Arch, Oval Plaza and Temple of Artemis', 10, 'Typically opens at 08:00; closing hours vary by season.', 180, [32.275, 35.891], 'jerash.webp'),
    place('amman', 'Amman', 'Amman', 'Culture', 'Life across seven hills', 'Explore downtown markets, the Citadel and contemporary cafés on the surrounding hills.', 'The hilltop was occupied in antiquity, and the Roman city was known as Philadelphia.', 'Citadel, Roman Theater and downtown markets', 3, 'Citadel hours vary by season; downtown is open throughout the day.', 240, [31.955, 35.935], 'amman.webp'),
    place('aqaba', 'Aqaba', 'Aqaba', 'Adventure', 'Where the desert meets the sea', 'Explore reefs on the Red Sea coast and walk the waterfront in the evening.', 'Aqaba has long served as a port and a crossroads between the Red Sea and inland routes.', 'Coral reefs, Aqaba Castle and the waterfront', 0, 'Beach and operator opening times vary.', 300, [29.532, 35.006], 'aqaba.webp'),
    place('ajloun', 'Ajloun', 'Ajloun', 'Nature', 'Wooded hills and a hilltop castle', 'Walk through oak forests and visit the castle overlooking the surrounding hills.', 'The castle was built in the Ayyubid period to guard routes through northern Jordan.', 'Ajloun Castle and forest trails', 3, 'Seasonal hours vary by attraction.', 180, [32.325, 35.728], 'ajloun.webp'),
    place('dana', 'Dana Biosphere Reserve', 'Tafilah', 'Nature', 'From highland village to valley floor', 'Follow trails from Dana village into a landscape that changes with elevation.', 'Dana village and its terraced hills reflect long traditions of farming and settlement.', 'Dana village, Wadi Dana and guided reserve trails', 0, 'Check trail access and prices with the reserve.', 360, [30.677, 35.609], 'dana.webp'),
];

export const categories = [
    {id:'stays', name:'Accommodation', type:'service', commission_rate:12},
    {id:'dining', name:'Restaurant', type:'service', commission_rate:10},
    {id:'guides', name:'Guide', type:'service', commission_rate:10},
    {id:'activities', name:'Activity', type:'service', commission_rate:14},
    ...['History','Culture','Nature','Adventure'].map(name => ({id:name.toLowerCase(),name,type:'destination',commission_rate:0})),
].map(category => ({...category, is_active:true}));

export const providers = [
    {id:'rum-camp', user_id:'operator', provider_type:'business', business_name:'Sand & Sky Camp', governorate:'Aqaba', category_id:'stays', license_number:'DEMO-WR-101', verification_status:'approved'},
    {id:'petra-inn', provider_type:'business', business_name:'Siq House', governorate:'Ma’an', category_id:'stays', verification_status:'approved'},
    {id:'balqa-stay', provider_type:'business', business_name:'Salt Shore Retreat', governorate:'Balqa', category_id:'stays', verification_status:'approved'},
    {id:'amman-table', provider_type:'business', business_name:'Olive House Kitchen', governorate:'Amman', category_id:'dining', verification_status:'approved'},
    {id:'guide-lina', provider_type:'guide', business_name:'Lina Haddad', governorate:'Ma’an', category_id:'guides', experience_years:8, description:'A local guide specializing in Nabataean heritage and desert routes.', verification_status:'approved'},
    {id:'aqaba-divers', provider_type:'business', business_name:'Coral Line Aqaba', governorate:'Aqaba', category_id:'activities', verification_status:'approved'},
    {id:'jerash-walks', provider_type:'business', business_name:'North Gate Walks', governorate:'Jerash', category_id:'activities', verification_status:'approved'},
    {id:'rum-trails', provider_type:'business', business_name:'Rum Trail Collective', governorate:'Aqaba', category_id:'activities', verification_status:'approved'},
];

const service = (id, provider_id, category_id, destination_id, name, description, service_type, price, pricing_type, booking_type, max_participants, duration_minutes, rating, requirements='') => ({
    id, provider_id, category_id, destination_id, name, description, service_type, price, pricing_type, booking_type, max_participants, duration_minutes, rating, requirements, status:'active',
});
export const services = [
    service('desert-camp','rum-camp','stays','wadi-rum','Sand & Sky Desert Camp','A private tent with breakfast and access to a stargazing terrace.','Camp',64,'night','resource',4,1140,4.9,'Check-in at 15:00 and check-out at 10:00.'),
    service('petra-guesthouse','petra-inn','stays','petra','Siq House Guestrooms','A quiet guesthouse a short drive from the Petra Visitor Center.','Guesthouse',48,'night','resource',4,1140,4.7),
    service('salt-shore','balqa-stay','stays','dead-sea','Salt Shore Retreat','Rooms overlooking a terraced garden near the Dead Sea.','Hotel',95,'night','resource',4,1140,4.8),
    service('olive-table','amman-table','dining','amman','Olive House Kitchen','Reserve a table for lunch or dinner featuring seasonal Jordanian dishes.','Restaurant',0,'booking','resource',8,90,4.8),
    service('petra-guide','guide-lina','guides','petra','Petra with Lina Haddad','A private full-day guide through Petra’s history, architecture and walking routes.','Guide',120,'day','full_day',6,480,4.9,'Wear shoes suitable for uneven stone. Entry fees are separate.'),
    service('aqaba-snorkel','aqaba-divers','activities','aqaba','South Beach Reef Snorkel','A small-group shore session over Aqaba’s coral reefs.','Activity',32,'person','capacity',8,120,4.8,'Participants must know how to swim. Minimum age: 12.'),
    service('jerash-walk','jerash-walks','activities','jerash','Jerash Archaeology Walk','A small-group introduction to the Roman streets and temples of Jerash.','Activity',22,'person','capacity',10,150,4.7,'Bring water and sun protection.'),
    service('rum-jeep','rum-trails','activities','wadi-rum','Wadi Rum Canyon Circuit','A guided desert excursion with stops for short walks and tea.','Activity',85,'group','appointment',6,180,4.9),
    service('rum-walk','rum-trails','activities','wadi-rum','Sunset Valley Walk','A shorter walking alternative through shaded sandstone valleys.','Activity',20,'person','capacity',8,120,4.6),
];

const listingPhotos = {
    'desert-camp':['camp.webp','Tents in a Wadi Rum desert camp'],
    'olive-table':['food.webp','Jordanian mansaf served on a platter'],
    'petra-guide':['siq.webp','The Siq at Petra'],
};
for (const item of services) {
    if (listingPhotos[item.id]) [item.image,item.image_alt]=listingPhotos[item.id];
}

export const resources = [
    ['camp-double','rum-camp','desert-camp','Dune double tent','tent',2,64,'replaces'],
    ['camp-family','rum-camp','desert-camp','Family tent','tent',4,92,'replaces'],
    ['siq-room','petra-inn','petra-guesthouse','Terrace twin room','room',2,48,'replaces'],
    ['siq-family','petra-inn','petra-guesthouse','Family room','room',4,72,'replaces'],
    ['salt-room','balqa-stay','salt-shore','Sea view double','room',2,95,'replaces'],
    ['salt-family','balqa-stay','salt-shore','Sea view suite','room',4,130,'replaces'],
    ['olive-two','amman-table','olive-table','Courtyard table for two','table',2,0,'replaces'],
    ['olive-eight','amman-table','olive-table','Dining room table for eight','table',8,0,'replaces'],
    ['lina-vehicle','guide-lina',null,'Air-conditioned SUV','vehicle',4,35,'adds'],
].map(([id,provider_id,service_id,name,resource_type,capacity,price,price_mode])=>({id,provider_id,service_id,name,resource_type,capacity,price,price_mode,status:'active'}));

export const providerLanguages = ['Arabic','English','French'].map(language_code=>({provider_id:'guide-lina',language_code}));
export const providerDestinations = ['petra','wadi-rum','dead-sea'].map(destination_id=>({provider_id:'guide-lina',destination_id}));
export const defaultAvailability = services.flatMap(service => Array.from({length:7},(_,day)=>({
    id:service.id+'-'+day, service_id:service.id, provider_id:service.provider_id, destination_id:service.destination_id, resource_id:null, availability_type:'recurring', day_of_week:day, available_date:null,
    start_time:service.pricing_type==='night'?'15:00':service.category_id==='dining'?'12:00':service.category_id==='guides'?'08:00':'09:00',
    end_time:service.pricing_type==='night'?'20:00':service.category_id==='dining'?'21:30':'17:30', capacity:service.max_participants, is_available:true,is_active:true,
})));

export const posts = [
    {id:'p1',user_id:'maya',author:'Maya A.',post_type:'experience',destination_id:'wadi-rum',content:'We reached camp just before dusk. The walk back from the canyon was quiet enough to hear the wind moving through the sand.',images:['rum.webp','terrain.webp'],status:'published'},
    {id:'p2',user_id:'omar',author:'Omar K.',post_type:'question',destination_id:'petra',content:'For a first visit to Petra, would you split the Siq and Monastery across two mornings?',images:[],status:'published'},
    {id:'p3',user_id:'operator',author:'Sand & Sky Camp',post_type:'promotional',provider_id:'rum-camp',destination_id:'wadi-rum',content:'Our family tents are listed for the upcoming season. Ask us about the short sunset trail from camp.',images:['rum.webp'],status:'published'},
    {id:'p4',user_id:'lina',author:'Lina Haddad',post_type:'discussion',parent_id:'p2',content:'Two mornings give you more time for the Monastery steps and shaded stops.',images:[],status:'published'},
];

export const users = [
    {id:'tourist',first_name:'Jordan',last_name:'Traveler',email:'traveler@example.test',role:'tourist',status:'active'},
    {id:'operator',first_name:'Samir',last_name:'Saleh',email:'camp@example.test',role:'provider',status:'active'},
    {id:'admin',first_name:'Jordan',last_name:'Admin',email:'admin@example.test',role:'admin',status:'active'},
];
