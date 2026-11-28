import {state,id,get,save,dateIn,activeTrip,accessibleTrip,newTrip,addTripItem,tripItems,destination,service,resourceList,languages} from './store.js';
import {visibleServices,bookingFields} from './discovery.js';
import {quote,timesFor,alternatives} from './commerce.js';
import {qs,esc,money,img,imageFor,button,link,empty,select,field,check,heading,map,actionForm,values,error,toast,modal,closeModal,words} from './ui.js';

const steps=['Travel dates and travelers','Budget and trip type','Tourism interests','Accommodation and food','Transportation and guides','Guide language and vehicle','Review preferences','Generate itinerary'];
let step=0,mode='ai',loading=false,prefs={};
const daysBetween=(a,b)=>Math.round((new Date(b)-new Date(a))/86400000);
const dayCount=trip=>daysBetween(trip.start_date,trip.end_date)+1;
const dayOptions=trip=>Array.from({length:dayCount(trip)},(_,i)=>[i+1,'Day '+(i+1)+' · '+dateIn(i,trip.start_date)]);
const newPrefs=()=>({title:'My Jordan journey',start_date:dateIn(1),end_date:dateIn(3),travelers_count:2,budget:350,trip_type:'Road trip', interests:['History'],accommodation_type:'Any',food_preferences:'',transportation_required:false,needs_guide:false,preferred_language:'English',guide_with_vehicle:false});

function wizardFields() {
    switch(step) {
        case 0: return `${field('Trip name','title','text',prefs.title,'required maxlength="80"')}${field('Arrival','start_date','date',prefs.start_date,'required min="'+dateIn()+'"')}${field('Departure','end_date','date',prefs.end_date,'required min="'+dateIn()+'"')}${field('Travelers','travelers_count','number',prefs.travelers_count,'required min="1" max="20"')}`;
        case 1: return `${field('Total budget (JOD)','budget','number',prefs.budget,'required min="0" step=".001"')}${select('Trip type','trip_type',['Road trip','Family trip','Weekend escape','Solo adventure','Cultural tour'],prefs.trip_type)}`;
        case 2: return `<fieldset><legend>Choose your interests</legend><div class="checks">${['History','Nature','Adventure','Culture'].map(value=>check(value,'interest-'+value,prefs.interests.includes(value))).join('')}</div></fieldset>`;
        case 3: return `${select('Accommodation','accommodation_type',['Any','Hotel','Camp','Guesthouse'],prefs.accommodation_type)}${field('Food preferences','food_preferences','text',prefs.food_preferences,'maxlength="150" placeholder="Vegetarian, local cooking…"')}`;
        case 4: return `<div class="checks">${check('Include transport estimates','transportation_required',prefs.transportation_required)}${check('Suggest a local guide','needs_guide',prefs.needs_guide)}</div>`;
        case 5: return `${select('Preferred guide language','preferred_language',[...new Set(['English',...state.provider_languages.map(row=>row.language_code)])],prefs.preferred_language)}<div class="checks">${check('Prefer a guide with a vehicle','guide_with_vehicle',prefs.guide_with_vehicle)}</div>`;
        case 6: return summary(prefs);
        case 7: return '<p>Generate a sample route using these preferences. You can edit each day before you book.</p>';
        default: return '';
    }
}
function summary(value) {
    return `<dl><dt>Dates and party</dt><dd>${esc(value.start_date)} to ${esc(value.end_date)} · ${value.travelers_count} travelers</dd><dt>Budget and travel style</dt><dd>${money(value.budget)} · ${esc(value.trip_type)}</dd><dt>Interests</dt><dd>${esc((value.interests||[]).join(', ')||'Open to suggestions')}</dd><dt>Accommodation and food</dt><dd>${esc(value.accommodation_type)} · ${esc(value.food_preferences||'Any food')}</dd><dt>Transportation and guiding</dt><dd>${value.transportation_required?'Transport estimate included':'Independent transport'} · ${value.needs_guide||value.guide_with_vehicle?esc(value.preferred_language)+(value.guide_with_vehicle?', with a vehicle':' guide'):'No guide requested'}</dd></dl>`;
}
function wizard() {
    if(loading) return `<div class="panel sheet stack" role="status" aria-busy="true"><h2>Assembling your itinerary</h2><p>Matching destinations and sample services to your dates.</p><div class="skeleton"></div><div class="skeleton"></div></div>`;
    if(mode==='manual') return `<div class="panel sheet"><h2>Create a manual trip</h2>${actionForm('manual-trip',`${field('Trip name','title','text',prefs.title,'required maxlength="80"')}${field('Arrival','start_date','date',prefs.start_date,'required min="'+dateIn()+'"')}${field('Departure','end_date','date',prefs.end_date,'required min="'+dateIn()+'"')}${field('Travelers','travelers_count','number',prefs.travelers_count,'required min="1" max="20"')}${field('Total budget (JOD)','budget','number',prefs.budget,'required min="0" step=".001"')}`,'Create trip')}</div>`;
    return `<div class="panel sheet stack"><ol class="steps" aria-label="Step ${step+1} of 8">${steps.map((name,i)=>`<li class="${i<=step?'done':''}" title="${name}"></li>`).join('')}</ol><p class="kicker">Step ${step+1} of 8</p><h2>${steps[step]}</h2>${actionForm('wizard',wizardFields(),step===7?'Generate sample itinerary':'Continue')}${step?button('Back','planner-back'):''}</div>`;
}
function itemDisplay(row,editable) {
    const place=destination(row.destination_id),item=service(row.service_id);
    return `<li>${img(place?.image||'',place?.name)}<strong>${esc(row.title)}</strong><br><small>${esc(row.start_at.slice(11,16))} · ${row.service_id?'Bookable service':'Informational stop'} · ${money(row.estimated_cost)}</small>
    ${row.notes?`<div class="muted">${esc(row.notes)}</div>`:''}
    ${item?`<a class="text-link" href="/marketplace/${esc(item.id)}">Service details</a>`:''}
    ${editable?`<div class="actions">${button('Edit','edit-trip-item',row.id)}${item?button('Replace','replace-trip-item',row.id):''}${button('Move up','move-trip-item',row.id+':-1')}${button('Move down','move-trip-item',row.id+':1')}${button('Remove','remove-trip-item',row.id)}</div>`:''}</li>`;
}
export function plannerPage(detail) {
    if(!prefs.start_date) prefs=newPrefs();
    const trip=detail==='new'?null:(detail?accessibleTrip(detail):activeTrip());
    if(detail && detail!=='new' && !trip) return heading('Your journey','Trip unavailable')+link('Start planning','/planner/new');
    if(!trip) return `${heading('Your journey','Plan your time in Jordan','Build your own itinerary or generate a sample plan using your preferences. Guest drafts are saved in this browser.')}
        <div class="tabs" aria-label="Planning mode">${button('Guided planner','plan-mode','ai',mode==='ai'?'primary':'secondary')}${button('Manual planner','plan-mode','manual',mode==='manual'?'primary':'secondary')}</div>${wizard()}`;
    const rows=tripItems(trip.id);
    const booked=trip.status==='booked';
    const info=rows.filter(row=>!row.service_id).reduce((sum,row)=>sum+row.estimated_cost,0);
    const total=rows.filter(row=>row.service_id).reduce((sum,row)=>sum+row.estimated_cost,0);
    const places=[...new Set(rows.map(row=>row.destination_id))].map(destination).filter(Boolean);
    return `${heading('Your itinerary',trip.title,trip.start_date+' to '+trip.end_date+' · '+trip.travelers_count+' travelers · '+words(trip.planning_type)+' plan')}
        <div class="tabs">${link('New trip','/planner/new')}${booked?link('View bookings','/account/bookings'):`${button('Add item','edit-trip-item','new')}${button('Trip dates and budget','edit-trip',trip.id)}${button('Save trip','save-trip',trip.id,'primary')}`}</div>
        <div class="split"><div class="stack">${dayOptions(trip).map(([number,label])=>{
            const dayRows=rows.filter(row=>row.day_number===number);
            return `<section class="panel"><h2>${esc(label)}</h2>${dayRows.length?`<ol class="timeline">${dayRows.map(row=>itemDisplay(row,!booked)).join('')}</ol>`:empty('No stops planned for this day.')}</section>`;
        }).join('')}</div><aside class="stack"><section class="panel"><h2>Trip summary</h2><p>Budget <strong>${money(trip.budget)}</strong></p><p>Bookable services <strong>${money(total)}</strong></p><p>Informational expenses <strong>${money(info)}</strong></p><p>Estimated total <strong>${money(total+info)}</strong></p>${total+info>trip.budget?'<p class="notice">The estimate is above your budget.</p>':''}${!booked&&rows.some(row=>row.service_id)?link('Review trip checkout','/checkout/trip?trip='+trip.id,'primary'):''}</section><section class="panel"><h2>Route preview</h2>${places.length?map(places):empty('Add a destination to preview your route.')}</section></aside></div>`;
}
function validateDates(form,data) {
    const span=daysBetween(data.start_date,data.end_date);
    if(!Number.isFinite(span)||span<0||span>13){error(form,'Choose a trip of 1 to 14 days. The end date must be on or after arrival.');return false;}
    return true;
}
function createTrip(data, type) {
    const {interests=[],...fields}=data;
    const trip=newTrip({...fields,travelers_count:Number(data.travelers_count),budget:Number(data.budget)},type);
    state.trip_interests.push(...interests.map(interest=>({id:id(),trip_id:trip.id,interest})));
    return trip;
}
function plannedService(trip,item,day,resource_id='',time=timesFor(item)[0]) {
    const date=dateIn(day-1,trip.start_date);
    const input={service_id:item.id,date,time,resource_id,participants_count:trip.travelers_count,quantity:1};
    const result=quote(input);
    if(result.error) return false;
    addTripItem(trip,{...result,destination_id:item.destination_id,day_number:day,title:item.name,item_type:'service',estimated_cost:result.total_price,notes:''});
    return true;
}
function plannedPlace(trip,place,day) {
    const date=dateIn(day-1,trip.start_date);
    addTripItem(trip,{destination_id:place.id,service_id:null,resource_id:null,day_number:day,title:place.name,item_type:'destination',start_at:date+'T10:00',end_at:date+'T12:00',estimated_cost:place.entry_fee*trip.travelers_count,notes:place.famous_for});
}
function generate() {
    const trip=createTrip(prefs,'ai');
    const candidates=state.destinations.filter(place=>place.is_active).sort((a,b)=>Number(prefs.interests.includes(b.category))-Number(prefs.interests.includes(a.category)));
    const listings=visibleServices();
    const days=dayCount(trip);
    for(let day=1;day<=days;day++) {
        const place=candidates[(day-1)%candidates.length];
        if(!place) break;
        plannedPlace(trip,place,day);
        let options=listings.filter(row=>row.destination_id===place.id && row.category_id==='activities');
        if(prefs.needs_guide||prefs.guide_with_vehicle) options=[...listings.filter(row=>row.destination_id===place.id&&row.category_id==='guides'&&languages(row).includes(prefs.preferred_language)),...options];
        const pick=options.find(row=>row.max_participants>=trip.travelers_count);
        if(pick) {
            const vehicle=pick.category_id==='guides'&&prefs.guide_with_vehicle?resourceList(pick).find(row=>row.capacity>=trip.travelers_count):null;
            plannedService(trip,pick,day,vehicle?.id||'',pick.booking_type==='full_day'?'08:00':'14:00');
        }
        if(day<days) {
            const stay=listings.find(row=>row.destination_id===place.id&&row.category_id==='stays'&&(prefs.accommodation_type==='Any'||row.service_type===prefs.accommodation_type));
            const room=stay&&resourceList(stay).find(row=>row.capacity>=trip.travelers_count);
            if(room) plannedService(trip,stay,day,room.id);
        }
        if(prefs.transportation_required) {
            const date=dateIn(day-1,trip.start_date);
            addTripItem(trip,{day_number:day,title:'Local transport estimate',item_type:'expense',start_at:date+'T08:00',end_at:date+'T08:30',estimated_cost:18,notes:'Informational cost for local transport.'});
        }
        if(prefs.food_preferences) {
            const date=dateIn(day-1,trip.start_date);
            addTripItem(trip,{day_number:day,title:'Meal estimate',item_type:'expense',start_at:date+'T19:00',end_at:date+'T20:00',estimated_cost:12*trip.travelers_count,notes:prefs.food_preferences});
        }
    }
    tripItems(trip.id).sort((a,b)=>a.start_at.localeCompare(b.start_at)).forEach((row,index)=>row.sort_order=index);
    save();
    location.href='/planner/'+trip.id;
}
export function plannerForm(name,form,refresh) {
    const data=values(form);
    if(name==='wizard') {
        if(step===0 && !validateDates(form,data)) return;
        if(step===2) prefs.interests=Object.keys(data).filter(key=>key.startsWith('interest-')).map(key=>key.slice(9));
        else if(step===4) Object.assign(prefs,{needs_guide:Boolean(data.needs_guide),transportation_required:Boolean(data.transportation_required)});
        else if(step===5) Object.assign(prefs,{preferred_language:data.preferred_language,guide_with_vehicle:Boolean(data.guide_with_vehicle)});
        else Object.assign(prefs,data);
        if(step===7){loading=true;refresh();setTimeout(generate,550);}
        else {step++;refresh(true);}
    }
    if(name==='manual-trip' && validateDates(form,data)) {
        const trip=createTrip(data,'manual');save();location.href='/planner/'+trip.id;
    }
    if(name==='trip-item') {
        const trip=accessibleTrip(data.trip_id);
        if(!trip||trip.status==='booked') return error(form,'This itinerary cannot be edited.');
        const current=data.item_id?get('trip_items',data.item_id):null;
        const date=dateIn(Number(data.day_number)-1,trip.start_date);
        let item={day_number:Number(data.day_number),title:data.title,estimated_cost:Number(data.estimated_cost||0),notes:data.notes||'',
            destination_id:data.destination_id||null,service_id:null,resource_id:null,item_type:data.destination_id?'destination':'expense',
            start_at:date+'T'+data.time,end_at:date+'T'+data.time};
        if(data.service_id) {
            const selected=service(data.service_id);
            if(!selected) return error(form,'Choose an available service.');
            const result=quote({...data,service_id:selected.id,date,participants_count:trip.travelers_count});
            if(result.error) return error(form,result.error);
            item={...item,...result,destination_id:selected.destination_id,item_type:'service',title:selected.name,estimated_cost:result.total_price};
        }
        if(!item.title?.trim()) return error(form,'Enter an item name.');
        if(current) Object.assign(current,item);else addTripItem(trip,item);
        save();closeModal();
        if(location.pathname.startsWith('/planner')) refresh();else location.href='/planner/'+trip.id;
        toast('Itinerary updated.');
    }
    if(name==='trip-settings' && validateDates(form,data)) {
        const trip=accessibleTrip(data.trip_id);
        if(!trip||trip.status==='booked') return error(form,'This itinerary cannot be edited.');
        const rows=tripItems(trip.id);
        if(rows.some(row=>row.day_number>dayCount(data))) return error(form,'Move or remove the later items before shortening this trip.');
        for(const row of rows) {
            const shift=daysBetween(trip.start_date,data.start_date);
            row.start_at=dateIn(shift,row.start_at.slice(0,10))+row.start_at.slice(10);
            row.end_at=dateIn(shift,row.end_at.slice(0,10))+row.end_at.slice(10);
        }
        Object.assign(trip,{title:data.title,start_date:data.start_date,end_date:data.end_date,budget:Number(data.budget)});
        save();closeModal();refresh();toast('Trip details updated.');
    }
}
export function plannerAction(action,key,refresh) {
    if(action==='plan-mode'){mode=key;step=0;refresh(true);}
    if(action==='planner-back'){step=Math.max(0,step-1);refresh(true);}
    if(action==='save-trip') {
        const trip=accessibleTrip(key);
        if(trip&&trip.status!=='booked'){trip.status='saved';save();toast('Trip saved in this browser.');}
    }
    if(action==='edit-trip') {
        const trip=accessibleTrip(key);
        if(trip) modal('Trip dates and budget',actionForm('trip-settings',hidden('trip_id',key)+field('Trip name','title','text',trip.title,'required maxlength="80"')+field('Arrival','start_date','date',trip.start_date,'required min="'+dateIn()+'"')+field('Departure','end_date','date',trip.end_date,'required min="'+dateIn()+'"')+field('Budget (JOD)','budget','number',trip.budget,'required min="0" step=".001"')));
    }
    if(action==='edit-trip-item'||action==='replace-trip-item') openItem({row:get('trip_items',key),replace:action==='replace-trip-item'});
    if(action==='add-place'||action==='add-service') {
        let trip=activeTrip();
        if(!trip||trip.status==='booked'){trip=newTrip();save();}
        openItem({trip,place:action==='add-place'?destination(key):null,item:action==='add-service'?service(key):null});
    }
    if(action==='remove-trip-item') {
        const row=get('trip_items',key),trip=row&&accessibleTrip(row.trip_id);
        if(trip?.status!=='booked'&&trip) {state.trip_items=state.trip_items.filter(item=>item.id!==key);save();refresh();toast('Item removed.');}
    }
    if(action==='move-trip-item') {
        const [itemKey,direction]=key.split(':'),row=get('trip_items',itemKey),trip=row&&accessibleTrip(row.trip_id);
        if(!trip||trip.status==='booked') return;
        const items=tripItems(trip.id).filter(item=>item.day_number===row.day_number);
        const next=items[items.indexOf(row)+Number(direction)];
        if(next){[row.sort_order,next.sort_order]=[next.sort_order,row.sort_order];save();refresh();qs('[data-action="move-trip-item"][data-key="'+key+'"]')?.focus();}
    }
}
const hidden=(name,value)=>`<input type="hidden" name="${name}" value="${esc(value)}">`;
function openItem({row,replace=false,trip,place,item}={}) {
    trip=trip || (row?accessibleTrip(row.trip_id):accessibleTrip(location.pathname.split('/')[2])||activeTrip());
    if(!trip||trip.status==='booked') return;
    item=item||service(row?.service_id);
    const choices=replace&&item?alternatives(item):visibleServices();
    const placeOptions=state.destinations.filter(row=>row.is_active).map(row=>[row.id,row.name]);
    const currentService=replace?choices[0]:item;
    if(replace&&!currentService) return toast('No similar service is available.');
    const booking=row?{time:row.start_at.slice(11,16),resource_id:row.resource_id,quantity:row.quantity}: {};
    modal(row?(replace?'Replace service':'Edit itinerary item'):'Add itinerary item',
        actionForm('trip-item',hidden('trip_id',trip.id)+hidden('item_id',row?.id||'')+
            select('Trip day','day_number',dayOptions(trip),row?.day_number||1)+
            select('Service','service_id',[[ '', 'No booking · destination or expense'],...choices.map(row=>[row.id,row.name])],currentService?.id||'')+
            `<div class="stack" id="item-fields" data-place="${esc(place?.id||row?.destination_id||'')}" data-booking="${esc(JSON.stringify(booking))}"></div>`+
            field('Notes','notes','text',row?.notes||'','maxlength="200"')+
            `<template id="item-info">${select('Destination','destination_id',[[ '', 'No destination'],...placeOptions],place?.id||row?.destination_id||'')}${field('Item name','title','text',row?.title||place?.name||'','required maxlength="100"')}${field('Time','time','time',row?.start_at.slice(11,16)||'10:00','required')}${field('Estimated cost (JOD)','estimated_cost','number',row?.estimated_cost ?? ((place?.entry_fee||0)*trip.travelers_count),'min="0" step=".001"')}</template>`,row?'Save item':'Add item'));
    updateItemFields(qs('#modal form'));
}
export function updateItemFields(form) {
    const selected=service(form.elements.service_id.value),node=qs('#item-fields',form);
    if(selected) {
        const booking=JSON.parse(node.dataset.booking);
        if(!timesFor(selected).includes(booking.time)) booking.time='';
        node.innerHTML=bookingFields(selected,booking,false);
        const date=qs('[name="date"]',node);
        date.closest('label').remove();
    } else {
        node.innerHTML=qs('#item-info',form).innerHTML;
    }
}
