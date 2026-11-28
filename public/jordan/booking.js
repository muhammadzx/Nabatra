import {state,id,get,save,user,dateIn,accessibleTrip,tripItems,service,provider,notify,timestamp,resourceList} from './store.js';
import {bookingFields} from './discovery.js';
import {quote,previewOrder,placeOrder,cancellation,cancelBooking,rescheduleBooking,bookingStatus,settlementStatus,objectionEligible,alternatives,timesFor,previousRefunds} from './commerce.js';
import {qs,esc,money,when,words,heading,crumb,link,button,empty,badge,actionForm,values,field,select,text,error,toast,modal,closeModal,table} from './ui.js';

const hidden=(name,value)=>`<input type="hidden" name="${name}" value="${esc(value)}">`;
let orderKey=id();
const checkoutChoices=[['success','Approved test payment'],['decline','Declined test payment']];
const canSeeOrder=order=>order&&(order.user_id===state.currentUser||user()?.role==='admin');
const bookingOrder=booking=>booking&&get('booking_orders',booking.order_id);
const ownBooking=booking=>booking&&bookingOrder(booking)?.user_id===state.currentUser;
const canManageProvider=booking=>user()?.role==='provider'&&provider(service(booking.service_id)?.provider_id)?.user_id===state.currentUser;
const tripSource=()=>accessibleTrip(new URLSearchParams(location.search).get('trip'));
const fromTrip=trip=>tripItems(trip.id).filter(row=>row.service_id).map(row=>({
    service_id:row.service_id,resource_id:row.resource_id,date:row.start_at.slice(0,10),time:row.start_at.slice(11,16),
    participants_count:trip.travelers_count,quantity:row.quantity,trip_item_id:row.id,
}));
const singleSource=()=>{
    try {return JSON.parse(sessionStorage.getItem('jordan-checkout')||'null');}
    catch {return null;}
};

const lineTable=rows=>table(['Service','Start','Travelers','Total'],rows.map(row=>[
    esc(row.service_name)+(row.resource_name?'<br><small>'+esc(row.resource_name)+'</small>':''),esc(when(row.start_at)),esc(row.participants_count),esc(money(row.total_price)),
]),'Booking summary');

export function checkoutPage(detail) {
    const order=get('booking_orders',detail);
    if(order) {
        if(!canSeeOrder(order)) return heading('Checkout','Sign in to view this order')+link('Sign in','/account?next='+encodeURIComponent(location.pathname),'primary');
        return orderPage(order,new URLSearchParams(location.search).get('view')==='invoice');
    }
    if(detail!=='trip' && detail!=='service' && detail) return heading('Checkout','Order unavailable')+link('Open bookings','/account/bookings');
    const trip=detail==='trip'?tripSource():null;
    const single=detail!=='trip'?singleSource():null;
    if(detail==='trip'&&!trip || detail!=='trip'&&!single) return heading('Checkout','Choose an experience','Review a service or add bookable items to an itinerary first.')+link('Explore experiences','/marketplace');
    if(trip?.status==='booked') {
        const previous=state.booking_orders.find(row=>row.trip_id===trip.id);
        return heading('Checkout','This trip has already been booked')+link('View order','/checkout/'+previous?.id);
    }
    const inputs=trip?fromTrip(trip):[single];
    const preview=previewOrder(inputs);
    return `${heading('Simulated checkout',trip?.title||'Review your booking','Your selections are checked again at payment. Successful simulated payments confirm every item immediately.')}
    <div class="split"><section class="panel stack"><h2>Booking summary</h2>${preview.error?unavailable(inputs,preview,trip):lineTable(preview.bookings)}
    ${trip?link('Back to itinerary','/planner/'+trip.id):link('Back to service','/marketplace/'+single.service_id)}</section>
    <section class="panel stack"><h2>Payment</h2><p class="notice">Demo payment. No card or banking details are required.</p>
    ${!preview.error?`<p><strong class="metric">${money(preview.total)}</strong>Total in JOD</p>`:''}
    <details><summary>Cancellation policy</summary><p>Cancel at least 48 hours before the service for a full refund. Cancellation within 48 hours incurs 15%. Normal cancellation ends when the service starts.</p><p>Rescheduling with the same provider has no cancellation penalty. Price changes may result in an additional payment or a refund.</p></details>
    ${preview.error?'':user()?.role==='tourist'?actionForm('pay',hidden('order_type',trip?'trip':'service')+select('Payment scenario','scenario',checkoutChoices,'success'),'Pay and confirm'):link('Sign in as a tourist','/account?next='+encodeURIComponent(location.pathname+location.search),'primary')}</section></div>`;
}
function unavailable(inputs,preview,trip) {
    const selected=inputs[preview.index];
    const item=selected&&service(selected.service_id);
    const replacements=item?alternatives(item):[];
    return `<p class="error-msg" role="alert">${esc(item?item.name+' · ':'')}${esc(preview.error)}</p>${trip?'<p>Your itinerary is saved. Replace the unavailable item or change its time.</p>':''}
    ${replacements.length?`<h3>Similar experiences</h3><div class="actions">${replacements.map(choice=>trip?button(choice.name,'choose-alternative',selected.trip_item_id+':'+choice.id):link(choice.name,'/marketplace/'+choice.id)).join('')}</div>`:''}`;
}
function orderPage(order,invoice) {
    const rows=state.bookings.filter(row=>row.order_id===order.id);
    const payments=state.payments.filter(row=>row.order_id===order.id);
    return `${heading(invoice?'Simulated invoice':'Booking order',invoice?order.invoice_number:order.order_number,invoice?'Invoice for a simulated transaction.':'Your order was confirmed after simulated payment.')}
    <div class="stack"><section class="panel stack"><h2>${invoice?'Invoice details':'Booked experiences'}</h2><div>${badge(order.status)} · ${esc(when(order.paid_at))}</div>
    ${lineTable(rows)}<p><strong>Order total ${money(order.total_amount)}</strong></p>
    <div class="actions">${link(invoice?'View order':'View invoice','/checkout/'+order.id+(invoice?'':'?view=invoice'),'primary')}${invoice?button('Print invoice','print'):''}${link('Manage bookings','/account/bookings')}</div></section>
    <section class="panel"><h2>Payment activity</h2>${paymentTable(payments)}</section></div>`;
}
export function paymentTable(rows) {
    return table(['Reference','Type','Amount','Processed','Status'],rows.map(row=>[esc(row.transaction_reference),esc(words(row.transaction_type)),esc(money(row.amount)),esc(when(row.processed_at)),badge(row.status)]),'Payments');
}
export function bookingTable(rows,scope='tourist') {
    return table(['Service','Date and time','Amount','Status','Details'],rows.map(row=>[
        esc(row.service_name),esc(when(row.start_at)),esc(money(row.total_price)),badge(bookingStatus(row)),button('View','booking-detail',row.id+':'+scope),
    ]),'Bookings');
}
export function bookingDetail(key,scope) {
    const booking=get('bookings',key),order=bookingOrder(booking);
    if(!booking||!order||!(ownBooking(booking)||canManageProvider(booking)||user()?.role==='admin')) return;
    const status=bookingStatus(booking),changes=state.booking_changes.filter(row=>row.booking_id===key);
    const cancellationInfo=cancellation(booking);
    const review=state.reviews.find(row=>row.booking_id===key);
    const payments=state.payments.filter(row=>row.booking_id===key);
    const available=booking.provider_cancelled&&service(booking.service_id)?alternatives(service(booking.service_id)):[];
    modal(booking.service_name,`<p>${badge(status)} · ${esc(order.order_number)}</p><p>${esc(when(booking.start_at))} · ${booking.participants_count} travelers · <strong>${money(booking.total_price)}</strong></p>
    ${booking.resource_name?`<p>Resource · ${esc(booking.resource_name)}</p>`:''}
    ${scope==='tourist'||scope==='admin'?link('Order and invoice','/checkout/'+order.id):`<p>Settlement · ${badge(settlementStatus(booking))} · ${esc(when(booking.settlement_due_at))}</p>`}
    ${booking.cancellation_reason?`<p>Cancellation reason · ${esc(booking.cancellation_reason)}</p>`:''}
    ${payments.length?`<h3>Booking payment activity</h3>${paymentTable(payments)}`:''}
    ${changes.length?`<h3>Previous changes</h3>${table(['Previous time','New time','Price adjustment'],changes.map(row=>[esc(when(row.old_start_at)),esc(when(row.new_start_at)),esc(money(row.new_price-row.old_price))]),'Booking changes')}`:''}
    <div class="actions" style="margin-top:1rem">
    ${scope==='tourist'&&ownBooking(booking)&&cancellationInfo.allowed?button('Reschedule','reschedule',key)+button('Cancel booking','cancel-booking',key,'danger'):''}
    ${scope==='provider'&&canManageProvider(booking)&&cancellationInfo.allowed?button('Cancel as provider','provider-cancel',key,'danger'):''}
    ${scope==='tourist'&&ownBooking(booking)&&objectionEligible(booking)?button('Submit financial objection','file-objection',key):''}
    ${scope==='tourist'&&ownBooking(booking)&&status==='completed'&&!review?button('Write review','write-review',key):''}</div>
    ${scope==='tourist'&&available.length?`<h3>Alternative services</h3><p>Your refund and separate 15% compensation are recorded. You can choose an alternative and review its own price.</p><div class="actions">${available.map(row=>link(row.name,'/marketplace/'+row.id+'?replacement='+key)).join('')}</div>`:''}`);
}
export function updateListingQuote(form) {
    const result=quote(values(form)),node=qs('#service-quote',form);
    if(node) node.textContent=result.error || 'Available · '+money(result.total_price);
}
export function bookingAction(action,key) {
    const [bookingKey,scope]=key.split(':');
    const booking=get('bookings',bookingKey);
    if(action==='booking-detail') return bookingDetail(bookingKey,scope);
    if(action==='print') return print();
    if(action==='choose-alternative') {
        const row=get('trip_items',bookingKey),trip=row&&accessibleTrip(row.trip_id),item=service(scope);
        if(!trip||!item||trip.status==='booked') return;
        const resource=resourceList(item).find(row=>row.capacity>=trip.travelers_count);
        return modal('Replace '+row.title,actionForm('checkout-alternative',hidden('service_id',item.id)+hidden('trip_item_id',row.id)+bookingFields(item,{date:row.start_at.slice(0,10),resource_id:item.booking_type==='resource'?resource?.id:''},false),'Replace service'));
    }
    if(!booking) return;
    if((action==='cancel-booking'&&ownBooking(booking))||(action==='provider-cancel'&&canManageProvider(booking))) {
        const isProvider=action==='provider-cancel';
        const terms=cancellation(booking);
        if(!terms.allowed) return toast('The service has already started.');
        const content=isProvider?
            `<p>Full refund ${money(booking.total_price)}</p><p>Separate compensation ${money(booking.total_price*.15)}</p>`:
            `<p>Refund ${money(terms.refund)} · Cancellation penalty ${money(terms.penalty)}</p><p>Cancellation is free at least 48 hours before the service starts.</p>`;
        return modal('Confirm cancellation',actionForm('cancel-booking',content+hidden('booking_id',booking.id)+hidden('scope',isProvider?'provider':'tourist')+text('Reason','reason','','required maxlength="320"'),'Confirm cancellation'));
    }
    if(action==='reschedule'&&ownBooking(booking)) {
        const item=service(booking.service_id);
        return modal('Reschedule '+booking.service_name,actionForm('reschedule',hidden('booking_id',booking.id)+bookingFields(item,{date:booking.start_at.slice(0,10),time:booking.start_at.slice(11,16),resource_id:booking.resource_id,quantity:booking.quantity},false)+select('Additional payment scenario','scenario',checkoutChoices,'success')+'<p class="notice" id="reschedule-price" role="status">No cancellation penalty applies.</p>','Confirm new time'));
    }
    if(action==='file-objection'&&ownBooking(booking)&&objectionEligible(booking)) return modal('Financial objection',actionForm('file-objection',hidden('booking_id',booking.id)+'<p>Submit an objection within 30 days of service completion. Include sample evidence only.</p>'+text('Reason','reason','','required maxlength="500"')+field('Evidence reference','evidence','text','','maxlength="200" placeholder="For example, demo receipt reference"'),'Submit objection'));
    if(action==='write-review'&&ownBooking(booking)&&bookingStatus(booking)==='completed') return modal('Review your experience',actionForm('write-review',hidden('booking_id',booking.id)+select('Rating','rating',[[5,'5 · Excellent'],[4,'4 · Good'],[3,'3 · Fair'],[2,'2 · Poor'],[1,'1 · Very poor']],5)+text('Review','comment','','required maxlength="500"'),'Publish review'));
}
export function updateReschedule(form) {
    const data=values(form),booking=get('bookings',data.booking_id);
    if(!booking) return;
    const preview=quote({...data,service_id:booking.service_id,participants_count:booking.participants_count},{ignore:booking.id,rate:booking.commission_rate});
    const difference=preview.total_price-booking.total_price;
    qs('#reschedule-price',form).textContent=preview.error||(difference>0?'Additional payment '+money(difference):difference<0?'Refund '+money(-difference):'No price change.')+' No cancellation penalty applies.';
}
export function bookingForm(name,form,refresh) {
    const data=values(form);
    if(name==='select-service') {
        const result=quote(data);
        if(result.error) return error(form,result.error);
        const replacement=new URLSearchParams(location.search).get('replacement');
        if(replacement&&ownBooking(get('bookings',replacement))&&get('bookings',replacement)?.provider_cancelled) data.replacement_for_id=replacement;
        sessionStorage.setItem('jordan-checkout',JSON.stringify(data));location.href='/checkout/service';return;
    }
    if(name==='pay') {
        const trip=data.order_type==='trip'?tripSource():null;
        const single=singleSource();
        if(data.order_type==='trip'&&!trip || data.order_type==='service'&&!single) return error(form,'Your selection has expired.');
        const inputs=trip?fromTrip(trip):[single];
        const result=placeOrder(inputs,{trip,mode:data.scenario,key:orderKey,user_id:user()?.role==='tourist'?state.currentUser:null});
        if(result.error) {
            const latest=previewOrder(inputs);
            if(latest.error){refresh();return;}
            return error(form,result.error);
        }
        if(single?.replacement_for_id && !trip) {
            const original=get('bookings',single.replacement_for_id);
            const row=state.bookings.find(row=>row.order_id===result.order.id);
            if(original?.provider_cancelled&&ownBooking(original)&&!state.bookings.some(item=>item.replacement_for_id===original.id)) {
                row.replacement_for_id=original.id;save();
            }
        }
        if(!trip) sessionStorage.removeItem('jordan-checkout');
        location.href='/checkout/'+result.order.id;return;
    }
    if(name==='checkout-alternative') {
        const row=get('trip_items',data.trip_item_id),trip=row&&accessibleTrip(row.trip_id);
        if(!trip||trip.status==='booked'||data.date<trip.start_date||data.date>trip.end_date) return error(form,'Choose a date within the editable trip.');
        const result=quote({...data,participants_count:trip.travelers_count});
        if(result.error) return error(form,result.error);
        const item=service(result.service_id);
        const day_number=Math.round((new Date(data.date)-new Date(trip.start_date))/86400000)+1;
        const {trip_item_id,...bookingValues}=result;
        Object.assign(row,bookingValues,{title:item.name,destination_id:item.destination_id,day_number,estimated_cost:result.total_price});
        save();closeModal();refresh();toast('The alternative was added to your itinerary.');return;
    }
    const booking=get('bookings',data.booking_id);
    if(!booking) return error(form,'Booking unavailable.');
    if(name==='cancel-booking') {
        if(data.scope==='provider'?!canManageProvider(booking):!ownBooking(booking)) return error(form,'This action is unavailable.');
        const result=cancelBooking(booking,{by:data.scope,reason:data.reason});
        if(result.error) return error(form,result.error);
        closeModal();refresh();toast('Booking cancelled. Refund '+money(result.refund)+(result.compensation?' · Compensation '+money(result.compensation):''));return;
    }
    if(!ownBooking(booking)) return error(form,'This action is unavailable.');
    if(name==='reschedule') {
        const result=rescheduleBooking(booking,data,data.scenario==='decline');
        if(result.error) return error(form,result.error);
        closeModal();refresh();toast('Booking rescheduled. '+(result.difference?money(Math.abs(result.difference))+(result.difference>0?' additional payment.':' refunded.'):'No price change.'));return;
    }
    if(name==='file-objection') {
        if(!objectionEligible(booking)) return error(form,'The objection window has closed or an objection already exists.');
        state.financial_objections.push({id:id(),booking_id:booking.id,user_id:state.currentUser,reason:data.reason,evidence_path:data.evidence,status:'submitted',created_at:timestamp()});
        notify('Objection submitted','Earnings for this booking are frozen while the objection is reviewed.','/account/objections');save();
    }
    if(name==='write-review') {
        if(bookingStatus(booking)!=='completed'||state.reviews.some(row=>row.booking_id===booking.id)) return error(form,'You can review a completed booking once.');
        state.reviews.push({id:id(),booking_id:booking.id,rating:Number(data.rating),comment:data.comment,status:'published',created_at:timestamp()});save();
    }
    closeModal();refresh();toast(name==='file-objection'?'Objection submitted.':'Review published.');
}
