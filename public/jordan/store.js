import * as seed from './data.js';

export const id = () => globalThis.crypto?.randomUUID?.() ?? Math.random().toString(36).slice(2);
export const timestamp = () => new Date().toISOString();
export function dateIn(days = 0, start = new Date()) {
    const value = typeof start === 'string' ? new Date(start + 'T12:00:00') : new Date(start);
    value.setDate(value.getDate() + days);
    return [value.getFullYear(), value.getMonth()+1, value.getDate()].map(n=>String(n).padStart(2,'0')).join('-');
}

function initialState() {
    return {
        users:seed.users, provider_profiles:seed.providers, categories:seed.categories, destinations:seed.destinations,
        services:seed.services, service_resources:seed.resources, availability:seed.defaultAvailability, posts:seed.posts,
        provider_languages:seed.providerLanguages, provider_destinations:seed.providerDestinations,
        media:[{id:'petra-gallery',destination_id:'petra',image_path:'siq.webp',sort_order:1},{id:'rum-gallery',destination_id:'wadi-rum',image_path:'camp.webp',sort_order:1},{id:'camp-gallery',service_id:'desert-camp',image_path:'rum.webp',sort_order:1}], trips:[], trip_items:[], trip_interests:[], favorites:[], reactions:[], booking_orders:[],
        bookings:[], booking_changes:[], financial_transactions:[], payments:[], financial_objections:[], reviews:[],
        notifications:[], currentUser:null, guestToken:id(), activeTrip:null,
    };
}

const storageKey = 'jordan-smart-tourism-84-v1';
function readState() {
    try { return JSON.parse(globalThis.localStorage?.getItem(storageKey) || 'null') || {}; }
    catch { return {}; }
}
export const state = {...structuredClone(initialState()), ...readState()};
export function save() {
    try { globalThis.localStorage?.setItem(storageKey,JSON.stringify(state)); }
    catch { return false; }
    return true;
}
export const get = (table, key) => state[table].find(row=>String(row.id)===String(key));
export const user = () => get('users',state.currentUser);
export const destination = key => get('destinations',key);
export const service = key => get('services',key);
export const provider = key => get('provider_profiles',key);
export const category = key => get('categories',key);
export const locationFor = item => destination(item.destination_id)?.name || 'Jordan';
export const photo = item => item?.image || destination(item?.destination_id)?.image || '';
export const resourceList = item => state.service_resources.filter(row=>row.status==='active' && (row.service_id===item.id || (item.booking_type==='full_day' && row.provider_id===item.provider_id && row.resource_type==='vehicle')));
export const languages = item => state.provider_languages.filter(row=>row.provider_id===item.provider_id).map(row=>row.language_code);
export const tripItems = key => state.trip_items.filter(row=>row.trip_id===key).sort((a,b)=>a.day_number-b.day_number || a.sort_order-b.sort_order);
export function accessibleTrip(key) {
    const trip = get('trips',key);
    return trip && (trip.user_id ? trip.user_id===state.currentUser : trip.guest_token===state.guestToken) ? trip : undefined;
}
export function activeTrip() {
    return accessibleTrip(state.activeTrip);
}
export function login(key) {
    const target = get('users',key);
    if (!target || target.status!=='active') return false;
    state.currentUser = target.id;
    if(target.role==='tourist') state.trips.filter(trip=>!trip.user_id && trip.guest_token===state.guestToken).forEach(trip=>{
        trip.user_id=target.id;
        trip.guest_token=null;
    });
    save();
    return true;
}
export function notify(title,message,action_url,user_id=state.currentUser) {
    if(user_id) state.notifications.unshift({id:id(),user_id,title,message,action_url,read_at:null,created_at:timestamp()});
}
export function newTrip(prefs = {}, mode = 'manual') {
    const trip = {id:id(),user_id:state.currentUser,guest_token:state.currentUser?null:state.guestToken,
        title:'My Jordan journey',start_date:dateIn(1),end_date:dateIn(3),travelers_count:2,budget:350,
        ...prefs,planning_type:mode,status:'draft'};
    state.trips.unshift(trip);
    state.activeTrip=trip.id;
    return trip;
}
export function addTripItem(trip, input) {
    const row = {...input,id:id(),trip_id:trip.id,sort_order:tripItems(trip.id).length};
    state.trip_items.push(row);
    return row;
}
export function toggleFavorite(type,key) {
    const field=type+'_id';
    const owner=state.currentUser || state.guestToken;
    const existing=state.favorites.find(item=>item.user_id===owner && item[field]===key);
    if(existing) state.favorites.splice(state.favorites.indexOf(existing),1);
    else state.favorites.push({id:id(),user_id:owner,[field]:key,created_at:timestamp()});
    save();
    return !existing;
}
export const isFavorite = (type,key) => state.favorites.some(item=>item.user_id===(state.currentUser||state.guestToken) && item[type+'_id']===key);

export function seedExampleBookings() {
    if(state.booking_orders.some(order=>order.id==='demo-order')) return;
    const items=[
        {id:'demo-booking',date:dateIn(-5),status:'completed'},
        {id:'demo-upcoming',date:dateIn(6),status:'confirmed'},
        {id:'demo-settled',date:dateIn(-35),status:'completed'},
    ];
    for (const item of items) {
        const order_id=item.id==='demo-booking'?'demo-order':item.id+'-order';
        const end_at=item.date+'T10:00';
        state.booking_orders.push({id:order_id,user_id:'tourist',order_number:order_id.toUpperCase(),invoice_number:'INV-'+order_id.toUpperCase(),total_amount:100,order_type:'single_service',status:'paid',paid_at:timestamp()});
        state.bookings.push({
            id:item.id,order_id,service_id:'petra-guide',resource_id:null,trip_item_id:null,service_name:'Petra with Lina Haddad',
            start_at:item.date+'T08:00',end_at,participants_count:2,quantity:1,unit_price:100,total_price:100,commission_rate:10,
            commission_amount:10,provider_amount:90,status:item.status,settlement_due_at:dateIn(30,item.date)+'T10:00',
            completed_at:item.status==='completed'?end_at:null,objection_deadline:dateIn(30,item.date)+'T10:00',
        });
        state.payments.push({id:id(),order_id,transaction_reference:'PAY-'+order_id.toUpperCase(),transaction_type:'payment',amount:100,status:'succeeded',processed_at:end_at});
        for(const [transaction_type,beneficiary_party,amount] of [['provider_earning','provider',90],['platform_commission','platform',10]]) {
            state.financial_transactions.push({id:id(),booking_id:item.id,provider_id:'guide-lina',transaction_type,beneficiary_party,source_party:'booking_funds',amount,status:'recorded'});
        }
    }
    save();
}
