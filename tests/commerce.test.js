import {test} from 'node:test';
import assert from 'node:assert/strict';
import {state,dateIn,newTrip,get} from '../public/jordan/store.js';
import {quote,placeOrder,cancellation,refundBreakdown,jordanTime,settlementStatus,rescheduleBooking,cancelBooking,resolveObjection,objectionEligible} from '../public/jordan/commerce.js';

const start = dateIn(5);
const input={service_id:'desert-camp',resource_id:'camp-double',date:start,time:'15:00',quantity:1,participants_count:2};

test('checkout validates resources and never partially confirms an order',()=>{
    const startCount=state.bookings.length;
    assert.equal(quote({...input,participants_count:3}).error,'Choose an available resource with enough space for your group.');
    assert.ok(placeOrder([input,input],{user_id:'tourist'}).error);
    assert.ok(placeOrder([input],{user_id:'tourist',mode:'decline'}).error);
    assert.equal(state.bookings.length,startCount);
    assert.equal(state.payments.length,0);
    const trip=newTrip({start_date:start,end_date:dateIn(8)});
    const result=placeOrder([input],{user_id:'tourist',trip,key:'trip-test'});
    assert.ok(result.order);
    assert.equal(result.order.total_amount,64);
    assert.equal(trip.status,'booked');
    assert.equal(state.bookings.length,startCount+1);
    assert.equal(state.bookings.at(-1).settlement_due_at,dateIn(38)+'T23:59');
    assert.equal(placeOrder([input],{user_id:'tourist',trip,key:'trip-test'}).order.id,result.order.id);
    assert.equal(state.bookings.length,startCount+1);
    assert.ok(quote(input).error);
});

test('48-hour cancellation boundary and separate compensation',()=>{
    const booking=state.bookings.at(-1);
    const instant=jordanTime(booking.start_at);
    assert.deepEqual(cancellation(booking,instant-48*3600000),{allowed:true,penalty:0,refund:64});
    assert.deepEqual(cancellation(booking,instant-47*3600000),{allowed:true,penalty:9.6,refund:54.4});
    assert.deepEqual(cancellation(booking,instant),{allowed:false,penalty:0,refund:0});
    const result=cancelBooking(booking,{by:'provider',reason:'Demo disruption'});
    assert.equal(result.refund,64);
    assert.equal(result.compensation,9.6);
    assert.equal(state.payments.at(-1).transaction_type,'compensation');
    assert.equal(state.financial_transactions.at(-1).status,'outstanding');
});

test('failed rescheduling keeps the original reservation and price',()=>{
    const result=placeOrder([input],{user_id:'tourist'});
    const booking=state.bookings.find(row=>row.order_id===result.order.id);
    const old={...booking};
    const alternative={...input,date:dateIn(6),resource_id:'camp-family'};
    assert.ok(rescheduleBooking(booking,alternative,true).error);
    assert.deepEqual(booking,old);
    assert.equal(rescheduleBooking(booking,alternative).difference,28);
    assert.equal(booking.resource_id,'camp-family');
    assert.equal(state.booking_changes.at(-1).old_price,64);
});

test('objection calculations preserve the original commission split and freeze settlement',()=>{
    const booking={id:'completed-test',order_id:'order-test',service_id:'petra-guide',total_price:100,provider_amount:90,commission_amount:10,commission_rate:10,status:'completed',objection_deadline:dateIn(25)+'T10:00',settlement_due_at:dateIn(25)+'T10:00'};
    state.bookings.push(booking);
    assert.equal(objectionEligible(booking),true);
    assert.equal(objectionEligible(booking,jordanTime(booking.objection_deadline)+1),false);
    const row={id:'objection-test',booking_id:booking.id,user_id:'tourist',status:'submitted'};
    state.financial_objections.push(row);
    assert.equal(settlementStatus(booking),'frozen');
    assert.deepEqual(refundBreakdown(booking,40),{refund:40,platform:4,provider:36,max:100,remainingProvider:54,remainingPlatform:6});
    assert.ok(refundBreakdown(booking,65,40).error);
    assert.equal(resolveObjection(row,'approved',40,'Accepted').breakdown.refund,40);
    assert.equal(settlementStatus(booking),'pending');
    assert.equal(state.payments.at(-1).amount,40);
});
