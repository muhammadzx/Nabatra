import {state,destination,service,provider,category,isFavorite,resourceList,languages,dateIn,locationFor,photo} from './store.js';
import {timesFor,quote} from './commerce.js';
import {qs,all,esc,money,img,imageFor,button,link,badge,empty,select,field,heading,crumb,map,actionForm,values,modal,words} from './ui.js';

const visiblePlaces=()=>state.destinations.filter(place=>place.is_active);
export const visibleServices=()=>state.services.filter(item=>item.status==='active' && provider(item.provider_id)?.verification_status==='approved' && category(item.category_id)?.is_active);
const query=()=>new URLSearchParams(location.search);
const knownAsset = item => photo(item) || 'terrain.webp';
const mediaFor = (field,id) => state.media.filter(row=>row[field]===id).sort((a,b)=>a.sort_order-b.sort_order).map(row=>row.image_path);

export function placeCard(place) {
    return `<article class="listing">${img(knownAsset(place),place.image?place.name:'Illustrative terrain')}<div class="content"><p class="kicker">${esc(place.category)} · ${esc(place.governorate)}</p><h3><a href="/destinations/${esc(place.id)}">${esc(place.name)}</a></h3><p>${esc(place.tagline)}</p><div class="actions">${link('View destination','/destinations/'+place.id)}${button(isFavorite('destination',place.id)?'Saved':'Save','favorite','destination:'+place.id)}</div></div></article>`;
}
export function serviceCard(item) {
    return `<article class="listing">${img(knownAsset(item),photo(item)?item.image_alt||locationFor(item):'Illustrative terrain')}<div class="content"><p class="kicker">${esc(item.service_type)} · ${esc(locationFor(item))}</p><h3><a href="/marketplace/${esc(item.id)}">${esc(item.name)}</a></h3><p>${esc(item.description)}</p><p><strong>${money(item.price)}</strong> / ${esc(item.pricing_type)} · ★ ${esc(item.rating||'New')}</p><div class="actions">${link('View service','/marketplace/'+item.id+location.search)}${button(isFavorite('service',item.id)?'Saved':'Save','favorite','service:'+item.id)}</div></div></article>`;
}
export function home() {
    const places=visiblePlaces();
    qs('#featured').innerHTML=places.slice(0,6).map(place=>`<a class="destination" href="/destinations/${esc(place.id)}">${img(knownAsset(place), '')}<div><h3>${esc(place.name)}</h3><p>${esc(place.tagline)}</p></div></a>`).join('');
    qs('#home-geo').innerHTML=map(places);
    const region=qs('#home-map');
    const positions=[[28,54],[68,24],[70,72],[82,23],[53,38],[52,83]];
    region.innerHTML=places.slice(0,6).map((place,i)=>`<button type="button" class="pin" style="left:${positions[i][0]}%;top:${positions[i][1]}%" data-action="map-place" data-key="${esc(place.id)}">• <span>${esc(place.name)}</span></button>`).join('');
    qs('#home-services').innerHTML=[['Accommodation','Stay somewhere extraordinary','camp.webp'],['Restaurant','Taste local traditions','food.webp'],['Guide','Explore with a local guide','siq.webp'],['Activity','Find your next adventure','aqaba.webp']].map(([type,title,image])=>`<a class="home-service" href="/marketplace?type=${type}">${img(image,'')}<p class="eyebrow">${type}</p><h3>${title}</h3></a>`).join('');
    qs('#home-posts').innerHTML=state.posts.filter(post=>!post.parent_id&&post.status==='published').slice(0,3).map(post=>`<article class="home-service"><p class="eyebrow">${esc(post.post_type)}</p><h3>${esc(post.author)}</h3><p>${esc(post.content)}</p></article>`).join('');
    const motion=matchMedia('(prefers-reduced-motion: reduce)');
    const hero=qs('.hero-image'),terrain=qs('#terrain');
    let queued=false;
    addEventListener('scroll',()=>{if(queued||motion.matches)return;queued=true;requestAnimationFrame(()=>{hero.style.setProperty('--scroll',Math.min(scrollY*.18,130)+'px');queued=false;});},{passive:true});
    if('IntersectionObserver' in window && !motion.matches) {
        document.documentElement.classList.add('js');
        const observer=new IntersectionObserver(entries=>entries.forEach(entry=>{if(entry.isIntersecting){entry.target.classList.add('visible');observer.unobserve(entry.target);}}));
        all('.reveal').forEach(element=>observer.observe(element));
    }
    terrain.addEventListener('pointermove',event=>{
        if(motion.matches || event.pointerType==='touch') return;
        const box=terrain.getBoundingClientRect();
        terrain.style.setProperty('--rx',((event.clientY-box.top)/box.height-.5)*-5+'deg');
        terrain.style.setProperty('--ry',((event.clientX-box.left)/box.width-.5)*7+'deg');
    });
    terrain.addEventListener('pointerleave',()=>{terrain.style.setProperty('--rx','0deg');terrain.style.setProperty('--ry','0deg');});
}
export function mapPreview(key) {
    const place=destination(key);
    if(place) modal(place.name,`${imageFor(place,'detail-image')}<p>${esc(place.description)}</p><div class="actions">${link('View destination','/destinations/'+place.id,'primary')}${button('Add to trip','add-place',place.id)}</div>`);
}
export function placesPage(detail) {
    if(detail) {
        const place=visiblePlaces().find(row=>row.id===detail);
        if(!place) return heading('Discover','Destination unavailable')+link('Browse destinations','/destinations');
        const guides=visibleServices().filter(row=>row.category_id==='guides' && (row.destination_id===detail || state.provider_destinations.some(coverage=>coverage.provider_id===row.provider_id&&coverage.destination_id===detail)));
        const nearby=visibleServices().filter(row=>row.destination_id===detail && row.category_id!=='guides');
        return `${crumb('Destinations','/destinations')}${heading(place.category+' · '+place.governorate,place.name,place.description)}
        <div class="split"><div class="stack">${img(knownAsset(place),place.image?place.name:'Illustrative terrain','detail-image')}
        <article class="panel"><h2>History and highlights</h2><p>${esc(place.history)}</p><p><strong>See</strong> ${esc(place.famous_for)}</p></article>
        ${mediaFor('destination_id',detail).length?`<div class="gallery">${mediaFor('destination_id',detail).map(name=>img(name,place.name)).join('')}</div>`:''}</div>
        <aside class="panel stack"><h2>Plan your visit</h2><div><strong>Visiting hours</strong><br>${esc(place.hours)}</div><div><strong>Sample entry fee</strong><br>${place.entry_fee?money(place.entry_fee):'Varies by venue'}</div><div><strong>Suggested duration</strong><br>${place.recommended_duration/60} hours</div>
        <div class="actions">${button('Add to trip','add-place',place.id,'primary')}${button(isFavorite('destination',detail)?'Saved':'Save destination','favorite','destination:'+detail)}</div></aside></div>
        <section><h2>Local guides</h2><div class="grid">${guides.map(serviceCard).join('')||empty('There are no sample guides for this destination.')}</div></section>
        <section><h2>Nearby experiences</h2><div class="grid">${nearby.map(serviceCard).join('')||empty('There are no sample listings here yet.')}</div></section>`;
    }
    const places=visiblePlaces();
    return `${heading('Discover Jordan','Destinations','Find historic cities, coastal escapes and trails across the kingdom.')}
    <form id="place-filters" class="panel filter-panel filters-row">
    ${field('Search destinations','q','search',query().get('q')||'','placeholder="Try Petra"')}
    ${select('Category','category',[['','All categories'],...new Set(places.map(row=>row.category))])}
    ${select('Governorate','region',[['','All governorates'],...new Set(places.map(row=>row.governorate))])}
    <button class="btn">Apply filters</button></form>
    <p id="result-count" role="status"></p><div class="grid" id="browse-results"></div>
    <section class="panel" style="margin-top:1.3rem"><h2>Explore the map</h2>${map(places)}</section>`;
}
export function browseDestinations() {
    const form=qs('#place-filters');
    if(!form) return;
    const input=values(form);
    const rows=visiblePlaces().filter(place=>(!input.category||place.category===input.category)&&(!input.region||place.governorate===input.region)&&(!input.q||[place.name,place.description,place.governorate].join(' ').toLowerCase().includes(input.q.trim().toLowerCase())));
    qs('#result-count').textContent=rows.length+' destinations';
    qs('#browse-results').innerHTML=rows.map(placeCard).join('')||empty('No destinations match your filters.');
}

export function bookingFields(item,{date=dateIn(1),time='',participants_count=2,resource_id='',quantity=1}={},includePeople=true) {
    const resources=resourceList(item);
    const dates=date && date>=dateIn()?date:dateIn(1);
    const times=[...new Set([...timesFor(item),...state.availability.filter(rule=>rule.service_id===item.id&&rule.is_available).map(rule=>rule.start_time)])].sort();
    return `${field('Date','date','date',dates,'required min="'+dateIn()+'"')}
    ${select(item.pricing_type==='night'?'Check-in':'Time in Jordan','time',times,time||times[0],'required')}
    ${includePeople?field('Travelers','participants_count','number',Math.min(participants_count,item.max_participants),'required min="1" max="'+item.max_participants+'"'):''}
    ${item.pricing_type==='night'?field('Nights','quantity','number',quantity,'required min="1" max="30"'):''}
    ${resources.length?select(item.booking_type==='full_day'?'Guide vehicle':'Resource','resource_id',
        [[ '',item.booking_type==='full_day'?'No vehicle':'Choose a resource'],...resources.map(row=>[row.id,row.name+' · '+row.capacity+' people · '+(row.price_mode==='adds'?'+':'')+money(row.price)])],resource_id,item.booking_type==='resource'?'required':''):''}`;
}
export function marketplacePage(detail) {
    const search=query();
    if(detail) {
        const item=visibleServices().find(row=>row.id===detail);
        if(!item) return heading('Marketplace','Service unavailable')+link('Explore experiences','/marketplace');
        const company=provider(item.provider_id),place=destination(item.destination_id);
        const resources=resourceList(item);
        const listingReviews=state.reviews.filter(row=>row.status==='published'&&state.bookings.some(booking=>booking.id===row.booking_id&&booking.service_id===detail));
        const gallery=[...mediaFor('service_id',detail),...resources.flatMap(row=>mediaFor('resource_id',row.id))];
        return `${crumb('Marketplace','/marketplace')}${heading(item.service_type+' · '+locationFor(item),item.name,item.description)}
        <div class="split"><div class="stack">
        ${img(knownAsset(item),photo(item)?item.image_alt||locationFor(item):'Illustrative terrain','detail-image')}
        ${gallery.length?`<div class="gallery">${gallery.map(name=>img(name,item.name)).join('')}</div>`:''}
        <section class="panel"><h2>About this experience</h2><p><strong>${esc(company.business_name)}</strong> · ${badge('Verified provider')}</p>
        ${company.description?`<p>${esc(company.description)}</p>`:''}${company.experience_years?`<p>${company.experience_years} years of guiding experience</p>`:''}
        ${languages(item).length?`<p>Languages · ${esc(languages(item).join(', '))}</p><p>Coverage · ${esc(state.provider_destinations.filter(row=>row.provider_id===item.provider_id).map(row=>destination(row.destination_id)?.name).filter(Boolean).join(', '))}</p>`:''}
        <p>${item.duration_minutes} minutes · Up to ${item.max_participants} travelers · ★ ${esc(item.rating||'New')}</p>
        ${item.requirements?`<p><strong>Before you go</strong> ${esc(item.requirements)}</p>`:''}
        ${item.category_id==='dining'?`<p>${/^https:\/\//.test(company.menu_url||'')?`<a class="text-link" href="${esc(company.menu_url)}" rel="noopener noreferrer">External menu</a>`:'Sample menu · seasonal mezze, grilled vegetables and local breads.'}</p>`:''}
        ${place?`<a class="text-link" href="/destinations/${esc(place.id)}">Explore ${esc(place.name)}</a>`:''}</section>
        ${resources.length?`<section class="panel"><h2>${item.booking_type==='full_day'?'Optional guide vehicle':item.category_id==='dining'?'Available tables':'Accommodation options'}</h2>
        ${resources.map(resource=>`<details><summary>${esc(resource.name)} · ${resource.capacity} guests · ${money(resource.price)}</summary>
        <p>${esc(resource.description||words(resource.resource_type))}${resource.beds_count?' · '+resource.beds_count+' beds':''}${resource.has_air_conditioning?' · Air conditioning':''}</p>
        ${resource.vehicle_brand?`<p>${esc([resource.vehicle_brand,resource.vehicle_model,resource.vehicle_year].filter(Boolean).join(' '))}</p>`:''}</details>`).join('')}</section>`:''}
        <section class="panel"><h2>Reviews</h2>${listingReviews.map(row=>`<p><strong>★ ${row.rating}/5</strong> ${esc(row.comment)}</p>`).join('')||empty('No verified traveler reviews have been submitted.')}</section></div>
        <aside class="panel"><h2>Book this experience</h2><p><strong class="metric">${money(item.price)}</strong> per ${esc(item.pricing_type)}</p>
        ${actionForm('select-service','<input type="hidden" name="service_id" value="'+esc(detail)+'">'+bookingFields(item,{date:search.get('date')||dateIn(1),participants_count:Number(search.get('people')||2),quantity:search.get('date')&&search.get('end')?Math.max(1,Math.round((new Date(search.get('end'))-new Date(search.get('date')))/86400000)):1})+'<p id="service-quote" class="muted" role="status">Select a time and resource for your price.</p>','Review booking')}
        <div class="actions" style="margin-top:.8rem">${button('Add to trip','add-service',item.id)}${button(isFavorite('service',detail)?'Saved':'Save','favorite','service:'+detail)}</div></aside></div>`;
    }
    return `${heading('Tourism marketplace','Experiences in Jordan','Discover places to stay, local tables, guides and activities. Prices and availability are sample data.')}
    <form id="market-filters" class="panel filter-panel filters-row">
    ${field('Search listings','q','search',search.get('q')||'','placeholder="Try desert camp"')}
    ${select('Category','type',[['','All categories'],...state.categories.filter(row=>row.type==='service'&&row.is_active).map(row=>row.name),'Hotel','Camp','Guesthouse'],search.get('type')||'')}
    ${select('Location','location',[['','All destinations'],...visiblePlaces().map(row=>row.name)],search.get('location')||'')}
    ${field('Maximum price (JOD)','price','number','','min="0"')}
    ${select('Minimum rating','rating',[['','Any rating'],'4.5','4.7','4.9'])}
    ${field('Available from','date','date',search.get('date')||'','min="'+dateIn()+'"')}
    ${field('Available to','end','date',search.get('end')||'','min="'+dateIn()+'"')}
    ${field('Travelers','people','number',search.get('people')||'','min="1" max="20"')}
    ${select('Guide language','language',[['','Any language'],...new Set(state.provider_languages.map(row=>row.language_code))])}
    ${select('Guide vehicle','vehicle',[['','Any option'],['yes','Vehicle available'],['no','No vehicle']])}
    <button class="btn">Apply filters</button></form><p id="result-count" role="status"></p><div class="grid" id="browse-results"></div>`;
}
export function browseMarketplace() {
    const form=qs('#market-filters');
    if(!form) return;
    const f=values(form);
    if(f.end && f.date && f.end<f.date) {
        qs('#result-count').textContent='The end date must be on or after the start date.';
        qs('#browse-results').innerHTML=empty('Adjust the date range.');
        return;
    }
    const rows=visibleServices().filter(item=>{
        const resources=resourceList(item);
        const hasVehicle=resources.some(row=>row.resource_type==='vehicle');
        if(f.q && ![item.name,item.description,locationFor(item)].join(' ').toLowerCase().includes(f.q.trim().toLowerCase())) return false;
        if(f.type && f.type!==item.service_type && f.type!==category(item.category_id)?.name) return false;
        if(f.location && f.location!==locationFor(item)) return false;
        if(f.price && item.price>Number(f.price) || f.rating && item.rating<Number(f.rating)) return false;
        if(f.language && !languages(item).includes(f.language)) return false;
        if(f.vehicle && (item.category_id!=='guides' || (f.vehicle==='yes')!==hasVehicle)) return false;
        const people=Number(f.people||1);
        if(people>item.max_participants) return false;
        if(!f.date) return true;
        const nights=item.pricing_type==='night'&&f.end?Math.max(1,Math.round((new Date(f.end)-new Date(f.date))/86400000)):1;
        const choices=item.booking_type==='resource'?resources.map(row=>row.id):item.category_id==='guides'&&f.vehicle==='yes'?resources.filter(row=>row.resource_type==='vehicle').map(row=>row.id):[''];
        return timesFor(item).some(time=>choices.some(resource_id=>!quote({service_id:item.id,date:f.date,time,resource_id,participants_count:people,quantity:nights}).error));
    });
    const params=new URLSearchParams(Object.entries(f).filter(([,value])=>value!==''));
    history.replaceState(null,'',location.pathname+(params.size?'?'+params:''));
    qs('#result-count').textContent=rows.length+' experiences';
    qs('#browse-results').innerHTML=rows.map(serviceCard).join('')||empty('No experiences match your filters. Try another time, location or category.');
}
