import {state,id,dateIn,timestamp,service,provider,category,resourceList,notify,save,get} from './store.js';

const round = n => Math.round((n+Number.EPSILON)*1000)/1000;
export const jordanTime = value => new Date(/Z$|[+-]\d\d:\d\d$/.test(value||'')?value:value+'+03:00').getTime();
const localTime = ms => new Date(ms+10800000).toISOString().slice(0,16);
const day = 86400000;
const overlaps = (a,b) => jordanTime(a.start_at)<jordanTime(b.end_at) && jordanTime(b.start_at)<jordanTime(a.end_at);
const bookable = item => item.status==='active' && provider(item.provider_id)?.verification_status==='approved' && category(item.category_id)?.is_active;
const confirmed = item => item.status==='confirmed' || item.status==='completed';
const dateText = value => /^\d{4}-\d\d-\d\d$/.test(value||'');
const timeText = value => /^([01]\d|2[0-3]):[0-5]\d$/.test(value||'');
export const timesFor = item => item.pricing_type==='night'?['15:00','16:00','17:00','18:00']:item.booking_type==='full_day'?['08:00']:item.category_id==='dining'?['12:00','13:30','18:00','19:30']:['09:00','11:30','14:00','15:00'];

function rulesFor(item,resource,date) {
    const weekday=new Date(date+'T12:00:00Z').getUTCDay();
    const allRules=state.availability.filter(row=>row.is_active && row.service_id===item.id && (!row.resource_id || row.resource_id===resource?.id));
    const specific=allRules.filter(row=>row.availability_type==='specific_date' && row.available_date===date);
    const recurring=allRules.filter(row=>row.availability_type==='recurring' && row.day_of_week===weekday);
    const selected=specific.length?specific:recurring;
    const exact=selected.filter(row=>row.resource_id===resource?.id && row.resource_id);
    return exact.length?exact:selected;
}

export function quote(input, {ignore='', pending=[], rate}={}) {
    const item=service(input.service_id);
    if(!item || !bookable(item)) return {error:'This service is currently unavailable.'};
    const people=Number(input.participants_count);
    const nights=item.pricing_type==='night'?Number(input.quantity ?? 1):1;
    if(!dateText(input.date)||!timeText(input.time)||!Number.isInteger(people)||people<1||people>item.max_participants||!Number.isInteger(nights)||nights<1||nights>30) {
        return {error:'Enter a valid date, time, party size and number of nights.'};
    }
    const resource=resourceList(item).find(row=>row.id===input.resource_id);
    if((item.booking_type==='resource'&&!resource)||(input.resource_id&&!resource)||resource?.capacity<people) {
        return {error:'Choose an available resource with enough space for your group.'};
    }
    const start_at=input.date+'T'+input.time;
    const start=jordanTime(start_at);
    if(!Number.isFinite(start)||start<=Date.now()) return {error:'Select a future time.'};
    const end_at=item.pricing_type==='night'?dateIn(nights,input.date)+'T10:00':localTime(start+item.duration_minutes*60000);
    const request={start_at,end_at};
    const reservations=[...state.bookings.filter(row=>row.id!==ignore && confirmed(row)),...pending];
    const occupied=reservations.filter(slot=>overlaps(slot,request));
    const sameService=occupied.filter(slot=>slot.service_id===item.id);
    if(resource && occupied.some(slot=>slot.resource_id===resource.id)) return {error:'The selected resource is already booked for that time.'};
    if(item.booking_type==='full_day' && reservations.some(slot=>service(slot.service_id)?.provider_id===item.provider_id && slot.start_at.slice(0,10)===input.date)) {
        return {error:'The guide is booked on that date.'};
    }
    if(item.booking_type==='appointment' && sameService.length) return {error:'That appointment is already booked.'};
    for(let night=0;night<nights;night++) {
        const currentDate=dateIn(night,input.date);
        const rules=rulesFor(item,resource,currentDate);
        const matches=rules.filter(rule=>rule.start_time<=input.time && rule.end_time>input.time && (item.pricing_type==='night'||end_at.slice(11,16)<=rule.end_time));
        const taken=item.booking_type==='capacity'?sameService.reduce((sum,slot)=>sum+slot.participants_count,0):0;
        if(matches.some(rule=>!rule.is_available) || !matches.some(rule=>rule.is_available && rule.capacity>=people+taken)) {
            return {error:'This date or time is unavailable. Try a different time, resource or service.'};
        }
    }
    const quantity=item.pricing_type==='person'?people:nights;
    const unit_price=resource?.price_mode==='replaces'?resource.price:item.price;
    const resource_price=resource?.price_mode==='adds'?resource.price:0;
    const total_price=round(unit_price*quantity+resource_price);
    const commission_rate=rate ?? category(item.category_id)?.commission_rate ?? 0;
    const commission_amount=round(total_price*commission_rate/100);
    return {service_id:item.id,resource_id:resource?.id||null,trip_item_id:input.trip_item_id||null,service_name:item.name,
        resource_name:resource?.name||null,start_at,end_at,participants_count:people,quantity,unit_price,resource_price,
        total_price,commission_rate,commission_amount,provider_amount:round(total_price-commission_amount)};
}

function payment(order_id,transaction_type,amount,extra={}) {
    const record={id:id(),order_id,transaction_reference:'PAY-'+id().slice(0,8).toUpperCase(),
        transaction_type,amount:round(amount),status:'succeeded',processed_at:timestamp(),...extra};
    state.payments.push(record);
    return record;
}
function transaction(booking,transaction_type,source_party,beneficiary_party,amount,extra={}) {
    if(amount<=0) return null;
    const record={id:id(),booking_id:booking.id,provider_id:service(booking.service_id)?.provider_id,
        reference:'TX-'+id().slice(0,8).toUpperCase(),transaction_type,source_party,beneficiary_party,
        amount:round(amount),status:'recorded',created_at:timestamp(),...extra};
    state.financial_transactions.push(record);
    return record;
}
function recognize(booking) {
    transaction(booking,'provider_earning','booking_funds','provider',booking.provider_amount);
    transaction(booking,'platform_commission','booking_funds','platform',booking.commission_amount);
}
export function previewOrder(inputs) {
    if(!inputs.length) return {error:'Add at least one service to check out.'};
    const bookings=[];
    for(const [index,input] of inputs.entries()) {
        const booking=quote(input,{pending:bookings});
        if(booking.error) return {...booking,index};
        bookings.push(booking);
    }
    return {bookings,total:round(bookings.reduce((sum,row)=>sum+row.total_price,0))};
}
export function placeOrder(inputs,{trip=null,mode='success',key=id(),user_id=null}={}) {
    const existing=state.booking_orders.find(row=>row.idempotency_key===key);
    if(existing) return {order:existing};
    if(!user_id) return {error:'Sign in as a tourist before paying.'};
    if(trip && !inputs.every(input=>input.date>=trip.start_date && input.date<=trip.end_date)) {
        return {error:'Each service must start within the trip dates.'};
    }
        const preview=previewOrder(inputs);
    if(preview.error) return preview;
    if(trip && preview.bookings.some(row=>row.end_at.slice(0,10)>trip.end_date)) {
        return {error:'Complete every booked service within the trip dates.'};
    }
    if(mode==='decline') return {error:'The simulated payment was declined. You can retry with the approved scenario.'};
    const order_id=id();
    const token=order_id.slice(0,8).toUpperCase();
    const order={id:order_id,user_id,trip_id:trip?.id||null,idempotency_key:key,order_number:'JO-'+token,invoice_number:'INV-'+token,
        order_type:trip?'full_trip':'single_service',total_amount:preview.total,status:'paid',paid_at:timestamp()};
    const latest=Math.max(...preview.bookings.map(row=>jordanTime(row.end_at)),trip?jordanTime(trip.end_date+'T23:59'):0);
    state.booking_orders.push(order);
    for(const row of preview.bookings) {
        const booking={...row,id:id(),order_id,status:'confirmed',confirmed_at:timestamp(),
            settlement_due_at:localTime((trip?latest:jordanTime(row.end_at))+30*day),objection_deadline:localTime(jordanTime(row.end_at)+30*day)};
        state.bookings.push(booking);
        recognize(booking);
    }
    payment(order_id,'payment',order.total_amount);
    if(trip) trip.status='booked';
    notify('Booking confirmed',order.order_number+' is confirmed.','/checkout/'+order_id,user_id);
    save();
    return {order};
}
export function bookingStatus(booking,now=Date.now()) {
    return booking.status==='confirmed' && jordanTime(booking.end_at)<=now?'completed':booking.status;
}
export function settlementStatus(booking,now=Date.now()) {
    if(state.financial_objections.some(row=>row.booking_id===booking.id && row.status==='submitted')) return 'frozen';
    if(bookingStatus(booking,now)!=='completed') return booking.status==='cancelled'?'cancelled':'pending';
    return jordanTime(booking.settlement_due_at)<=now?'settled':'pending';
}
export function cancellation(booking,now=Date.now()) {
    const hours=(jordanTime(booking.start_at)-now)/3600000;
    const allowed=booking.status==='confirmed' && hours>0;
    const penalty=allowed && hours<48?round(booking.total_price*.15):0;
    return {allowed,penalty,refund:allowed?round(booking.total_price-penalty):0};
}
export function cancelBooking(booking,{by='tourist',reason=''}={}) {
    const terms=cancellation(booking);
    if(!terms.allowed) return {error:'This booking can no longer be cancelled.'};
    const fromProvider=by==='provider';
    const refund=fromProvider?booking.total_price:terms.refund;
    const penalty=fromProvider?0:terms.penalty;
    const compensation=fromProvider?round(booking.total_price*.15):0;
    booking.status='cancelled';
    booking.cancelled_at=timestamp();
    booking.cancelled_by=state.currentUser;
    booking.cancellation_reason=reason;
    booking.cancellation_penalty_amount=penalty;
    booking.provider_cancelled=fromProvider;
    payment(booking.order_id,'refund',refund,{booking_id:booking.id});
    transaction(booking,'refund_adjustment','provider','tourist',booking.provider_amount);
    transaction(booking,'refund_adjustment','platform','tourist',booking.commission_amount);
    transaction(booking,'cancellation_penalty','tourist','provider',penalty);
    if(compensation) {
        const liability=transaction(booking,'compensation','provider','tourist',compensation,{status:'outstanding'});
        payment(booking.order_id,'compensation',compensation,{booking_id:booking.id,financial_transaction_id:liability.id});
    }
    const order=get('booking_orders',booking.order_id);
    if(state.bookings.filter(row=>row.order_id===order.id).every(row=>row.status==='cancelled')) order.status='cancelled';
    notify('Booking cancelled',booking.service_name+' was cancelled.','/account/bookings',order.user_id);
    save();
    return {refund,penalty,compensation};
}
export function rescheduleBooking(booking,input,decline=false) {
    if(!cancellation(booking).allowed) return {error:'This booking can no longer be rescheduled.'};
    const update=quote({...input,service_id:booking.service_id,participants_count:booking.participants_count,trip_item_id:booking.trip_item_id},{ignore:booking.id,rate:booking.commission_rate});
    if(update.error) return update;
    const order=get('booking_orders',booking.order_id);
    const trip=get('trips',order.trip_id);
    if(trip && (input.date<trip.start_date || input.date>trip.end_date || update.end_at.slice(0,10)>trip.end_date)) return {error:'Choose a new time within the trip dates.'};
    const difference=round(update.total_price-booking.total_price);
    if(decline && difference>0) return {error:'The additional simulated payment was declined. Your original booking is still confirmed.'};
    state.booking_changes.push({id:id(),booking_id:booking.id,changed_by:state.currentUser,old_resource_id:booking.resource_id,new_resource_id:update.resource_id,
        old_start_at:booking.start_at,old_end_at:booking.end_at,new_start_at:update.start_at,new_end_at:update.end_at,
        old_price:booking.total_price,new_price:update.total_price,created_at:timestamp()});
    if(difference) payment(order.id,difference>0?'payment':'refund',Math.abs(difference),{booking_id:booking.id});
    const providerDelta=round(update.provider_amount-booking.provider_amount);
    const platformDelta=round(update.commission_amount-booking.commission_amount);
    transaction(booking,providerDelta>0?'provider_earning':'refund_adjustment',providerDelta>0?'booking_funds':'provider',providerDelta>0?'provider':'tourist',Math.abs(providerDelta));
    transaction(booking,platformDelta>0?'platform_commission':'refund_adjustment',platformDelta>0?'booking_funds':'platform',platformDelta>0?'platform':'tourist',Math.abs(platformDelta));
    Object.assign(booking,update,{objection_deadline:localTime(jordanTime(update.end_at)+30*day)});
    const all=state.bookings.filter(row=>row.order_id===order.id);
    const latest=trip?Math.max(jordanTime(trip.end_date+'T23:59'),...all.filter(row=>row.status!=='cancelled').map(row=>jordanTime(row.end_at))):jordanTime(booking.end_at);
    for(const row of (trip?all:[booking])) row.settlement_due_at=localTime(latest+30*day);
    const tripItem=get('trip_items',booking.trip_item_id);
    if(tripItem) Object.assign(tripItem,{start_at:update.start_at,end_at:update.end_at,resource_id:update.resource_id,estimated_cost:update.total_price});
    order.total_amount=round(order.total_amount+difference);
    save();
    return {difference};
}
export function objectionEligible(booking,now=Date.now()) {
    return bookingStatus(booking,now)==='completed' && jordanTime(booking.objection_deadline)>=now && !state.financial_objections.some(row=>row.booking_id===booking.id);
}
export function refundBreakdown(booking,rate,previous=0) {
    const original=booking.total_price;
    const max=original?Math.max(0,(original-previous)/original*100):0;
    if(!Number.isFinite(rate)||rate<0||rate>max) return {error:'Enter a percentage from 0 to '+Math.floor(max*1000)/1000+'.',max};
    const refund=round(original*rate/100);
    const platform=round(refund*booking.commission_rate/100);
    const provider=round(refund-platform);
    const previousPlatform=round(previous*booking.commission_rate/100);
    return {refund,platform,provider,max,remainingProvider:round(booking.provider_amount-provider-(previous-previousPlatform)),remainingPlatform:round(booking.commission_amount-platform-previousPlatform)};
}
export const previousRefunds = booking => round(state.payments.filter(row=>row.booking_id===booking.id && row.transaction_type==='refund' && row.status==='succeeded').reduce((sum,row)=>sum+row.amount,0));
export function resolveObjection(objection,decision,rate,response) {
    if(objection.status!=='submitted') return {error:'This objection has already been reviewed.'};
    const booking=get('bookings',objection.booking_id);
    const breakdown=refundBreakdown(booking,rate,previousRefunds(booking));
    if(decision==='approved' && (breakdown.error || breakdown.refund<=0)) return {error:breakdown.error||'An approved refund must be greater than zero.'};
    Object.assign(objection,{status:decision,refund_rate:decision==='approved'?rate:0,approved_amount:decision==='approved'?breakdown.refund:0,admin_response:response,reviewed_by:state.currentUser,reviewed_at:timestamp()});
    if(decision==='approved') {
        transaction(booking,'refund_adjustment','provider','tourist',breakdown.provider,{objection_id:objection.id});
        transaction(booking,'refund_adjustment','platform','tourist',breakdown.platform,{objection_id:objection.id});
        payment(booking.order_id,'refund',breakdown.refund,{booking_id:booking.id,objection_id:objection.id});
    }
    notify('Objection reviewed',response,'/account/objections',objection.user_id);
    save();
    return {breakdown};
}
export function alternatives(item) {
    return state.services.filter(row=>row.id!==item.id && row.category_id===item.category_id && bookable(row))
        .sort((a,b)=>Number(b.destination_id===item.destination_id)-Number(a.destination_id===item.destination_id));
}
