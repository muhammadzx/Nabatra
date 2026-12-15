import {state,user,id,get,provider,service,save,notify,timestamp,dateIn} from './store.js';
import {refundBreakdown,resolveObjection,settlementStatus,previousRefunds,bookingStatus} from './commerce.js';
import {bookingTable,paymentTable} from './booking.js';
import {dashboardLayout,notificationsPage,settingsPage} from './account.js';
import {providerWallet,licensePreview} from './provider.js';
import {qs,esc,when,money,words,heading,link,button,badge,empty,metric,chart,table,field,select,text,actionForm,values,error,toast,modal,closeModal} from './ui.js';

const sections=[['overview','Overview'],['users','Users'],['applications','Provider applications'],['providers','Providers'],['categories','Categories and commission'],['destinations','Destinations'],['services','Services'],['orders','Booking orders'],['bookings','Bookings'],['payments','Payments'],['invoices','Invoices'],['refunds','Refunds'],['compensation','Compensation'],['earnings','Provider earnings'],['settlements','Settlements'],['penalties','Outstanding penalties'],['objections','Financial objections'],['posts','Post moderation'],['comments','Comment moderation'],['reviews','Review moderation'],['notifications','Notifications'],['settings','Settings']];
const hidden=(name,value)=>`<input type="hidden" name="${name}" value="${esc(value)}">`;
const perPage=8;
let filters={q:'',status:'',sort:'new',page:1};
const allAssets=[['','No image'],['hero.webp','Petra'],['rum.webp','Wadi Rum'],['sea.webp','Dead Sea'],['terrain.webp','Illustrative terrain']];
const statusFor=row=>row.status||row.verification_status|| (row.is_active===undefined?'':row.is_active?'active':'inactive');
const titles=key=>sections.find(row=>row[0]===key)?.[1]||'Overview';
const allowed=()=>user()?.role==='admin'&&user()?.status==='active';
const orderLink=(row,invoice=false)=>link(invoice?'Invoice':'View order','/checkout/'+row.id+(invoice?'?view=invoice':''));
const reviewLink=(row,kind)=>button('Review','moderate',kind+':'+row.id);
const rowsFor={
    users:()=>state.users,
    applications:()=>state.provider_profiles.filter(row=>row.license_path||row.verification_status!=='approved'),
    providers:()=>state.provider_profiles,
    categories:()=>state.categories,
    destinations:()=>state.destinations,
    services:()=>state.services,
    orders:()=>state.booking_orders,
    bookings:()=>state.bookings.map(row=>({...row,status:bookingStatus(row)})),
    payments:()=>state.payments,
    invoices:()=>state.booking_orders,
    refunds:()=>state.payments.filter(row=>row.transaction_type==='refund'),
    compensation:()=>state.payments.filter(row=>row.transaction_type==='compensation'),
    settlements:()=>state.bookings.map(row=>({...row,status:settlementStatus(row)})),
    penalties:()=>state.financial_transactions.filter(row=>row.status==='outstanding'||row.transaction_type==='penalty_recovery'),
    objections:()=>state.financial_objections,
    posts:()=>state.posts.filter(row=>!row.parent_id),
    comments:()=>state.posts.filter(row=>row.parent_id),
    reviews:()=>state.reviews,
};
const person=row=>[row.first_name,row.last_name].filter(Boolean).join(' ');
const label=row=>row.name||row.business_name||row.service_name||row.author||row.order_number||row.transaction_reference||row.first_name||row.id;
function searchText(row) {
    return [label(row),...Object.values(row).filter(value=>typeof value==='string'),
        row.booking_id&&get('bookings',row.booking_id)?.service_name,
        row.provider_id&&provider(row.provider_id)?.business_name,
    ].filter(Boolean).join(' ').toLowerCase();
}
function listing(tab) {
    const source=rowsFor[tab]();
    const statuses=[...new Set(source.map(statusFor).filter(Boolean))].sort();
    const needle=filters.q.trim().toLowerCase();
    const rows=source.filter(row=>(!needle||searchText(row).includes(needle))&&(!filters.status||statusFor(row)===filters.status));
    rows.sort(filters.sort==='az'?(a,b)=>label(a).localeCompare(label(b)):(a,b)=>String(b.created_at||b.processed_at||b.paid_at||b.confirmed_at||'').localeCompare(String(a.created_at||a.processed_at||a.paid_at||a.confirmed_at||'')));
    const pages=Math.max(1,Math.ceil(rows.length/perPage));
    filters.page=Math.min(filters.page,pages);
    const pageRows=rows.slice((filters.page-1)*perPage,filters.page*perPage);
    const form=`<form class="panel filters-row" data-form="admin-filter">${field('Search records','q','search',filters.q,'placeholder="Name, reference or keyword"')}${select('Status','status',[[ '', 'All statuses'],...statuses.map(value=>[value,words(value)])],filters.status)}${select('Sort by','sort',[['new','Newest first'],['az','Name A–Z']],filters.sort)}<button class="btn">Apply filters</button></form>`;
    const current=filters.page;
    const start=Math.max(1,Math.min(current-2,pages-4));
    const numbers=pages<=7
        ? Array.from({length:pages},(_,i)=>i+1)
        : [...new Set([1,...Array.from({length:5},(_,i)=>start+i),pages])];
    const links=numbers.map((page,i)=>{
        const gap=page>numbers[i-1]+1?'<span aria-hidden="true">…</span>':'';
        return gap+(page===current
            ? `<span class="btn pagination__number" aria-current="page" aria-label="Page ${page}">${page}</span>`
            : button(page,'admin-page',page,'secondary pagination__number'));
    }).join('');
    const pager=`<span class="sr-only" role="status">${rows.length} records · Page ${current} of ${pages}</span>`+
        (pages>1?`<nav class="actions pagination pagination--centered" aria-label="Pagination">${current>1?button('Previous','admin-page',current-1):''}${links}${current<pages?button('Next','admin-page',current+1):''}</nav>`:'');
    return form+records(tab,pageRows)+pager;
}
function records(tab,rows) {
    if(tab==='users')return table(['Name','Email','Role','Status',''],rows.map(row=>[esc(person(row)),esc(row.email),esc(words(row.role)),badge(row.status),button('View user','admin-user',row.id)]),'Users');
    if(tab==='applications'||tab==='providers')return table(['Provider','Type','Governorate','Status',''],rows.map(row=>[esc(row.business_name),esc(words(row.provider_type)),esc(row.governorate),badge(row.verification_status),button('View','admin-provider',row.id)]),'Provider profiles');
    if(tab==='categories')return table(['Name','Type','Commission','Status',''],rows.map(row=>[esc(row.name),esc(words(row.type)),esc(row.commission_rate+'%'),badge(statusFor(row)),button('Edit','admin-category',row.id)]),'Categories');
    if(tab==='destinations')return table(['Destination','Governorate','Category','Status',''],rows.map(row=>[esc(row.name),esc(row.governorate),esc(row.category),badge(statusFor(row)),button('Edit','admin-destination',row.id)]),'Destinations');
    if(tab==='services')return table(['Service','Provider','Price','Status',''],rows.map(row=>[esc(row.name),esc(provider(row.provider_id)?.business_name),money(row.price),badge(row.status),button('Manage','admin-service',row.id)]),'Services');
    if(tab==='orders'||tab==='invoices')return table(['Order','Invoice','Type','Total','Status',''],rows.map(row=>[esc(row.order_number),esc(row.invoice_number),esc(words(row.order_type)),money(row.total_amount),badge(row.status),orderLink(row,tab==='invoices')]),'Orders');
    if(tab==='bookings')return bookingTable(rows,'admin');
    if(['payments','refunds','compensation'].includes(tab))return paymentTable(rows);
    if(tab==='settlements')return table(['Service','Provider amount','Due','Status',''],rows.map(row=>[esc(row.service_name),money(row.provider_amount),esc(when(row.settlement_due_at)),badge(row.status),button('View','booking-detail',row.id+':admin')]),'Settlements');
    if(tab==='penalties')return table(['Provider','Booking','Type','Amount','Status'],rows.map(row=>[esc(provider(row.provider_id)?.business_name),esc(get('bookings',row.booking_id)?.service_name),esc(words(row.transaction_type)),money(row.amount),badge(row.status)]),'Outstanding items');
    if(tab==='objections')return table(['Booking','Tourist','Reason','Status','Refund',''],rows.map(row=>[esc(get('bookings',row.booking_id)?.service_name),esc(person(get('users',row.user_id)||{})),esc(row.reason),badge(row.status),money(row.approved_amount),button('View objection','review-objection',row.id)]),'Financial objections');
    if(tab==='reviews')return table(['Service','Rating','Comment','Status',''],rows.map(row=>[esc(get('bookings',row.booking_id)?.service_name),esc(row.rating+'/5'),esc(row.comment),badge(row.status),reviewLink(row,'reviews')]),'Review moderation');
    return table(['Author','Type','Content','Status',''],rows.map(row=>[esc(row.author),esc(words(row.post_type)),esc(row.content),badge(row.status),reviewLink(row,'posts')]),'Community moderation');
}
export function adminPage(detail) {
    if(!allowed())return heading('Administration','Sign in as an administrator','Enter the administrator demo to manage the catalog, applications and financial objections.')+link('Demo sign-in','/account/login','primary');
    const tab=sections.some(row=>row[0]===detail)?detail:'overview';
    let content=heading('Administration',titles(tab),tab==='overview'?'Review marketplace activity and manage the Jordan tourism catalog.':'');
    if(tab==='overview') {
        const paid=state.payments.filter(row=>row.status==='succeeded'&&row.transaction_type==='payment');
        content+=`<div class="grid">${metric('Users',state.users.length)}${metric('Active catalog services',state.services.filter(row=>row.status==='active').length)}${metric('Payments received',money(paid.reduce((a,row)=>a+row.amount,0)))}${metric('Open objections',state.financial_objections.filter(row=>row.status==='submitted').length)}</div>
        <div class="grid">${chart('Bookings by status',['confirmed','completed','cancelled'].map(status=>[words(status),state.bookings.filter(row=>bookingStatus(row)===status).length]))}${chart('Provider verification',['pending','approved','rejected'].map(status=>[words(status),state.provider_profiles.filter(row=>row.verification_status===status).length]))}</div>
        <div class="actions">${link('Review applications','/admin/applications')}${link('Review objections','/admin/objections')}</div>`;
    }
    if(tab==='earnings')content+=providerWallet();
    if(tab==='notifications')content+=notificationsPage();
    if(tab==='settings')content+=settingsPage();
    if(tab==='destinations'||tab==='categories')content+=`<div class="actions">${button(tab==='destinations'?'Add destination':'Add category',tab==='destinations'?'admin-destination':'admin-category','new','primary')}</div>`;
    if(rowsFor[tab])content+=listing(tab);
    return dashboardLayout('admin','Admin workspace',tab,sections,content);
}
function objectionModal(row) {
    const booking=get('bookings',row.booking_id),tourist=get('users',row.user_id),item=service(booking.service_id),company=provider(item?.provider_id);
    const previous=previousRefunds(booking);
    const limit=refundBreakdown(booking,0,previous).max;
    const content=`<dl><dt>Booking</dt><dd>${esc(booking.service_name)} · ${esc(when(booking.start_at))}</dd><dt>Tourist</dt><dd>${esc(person(tourist||{}))}</dd>
    <dt>Provider</dt><dd>${esc(company?.business_name)}</dd><dt>Original price and commission</dt><dd>${money(booking.total_price)} · ${booking.commission_rate}%</dd><dt>Reason</dt><dd>${esc(row.reason)}</dd>
    <dt>Evidence reference</dt><dd>${esc(row.evidence_path||'No supporting reference')}</dd><dt>Previous refunds</dt><dd>${money(previous)}</dd><dt>Eligible refundable amount</dt><dd>${money(Math.max(0,booking.total_price-previous))}</dd></dl>`;
    if(row.status!=='submitted')return modal('Financial objection',content+`<p>${badge(row.status)} · ${money(row.approved_amount)}</p><p>${esc(row.admin_response)}</p>`);
    modal('Review financial objection',content+actionForm('admin-objection',hidden('objection_id',row.id)+select('Decision','decision',[['approved','Approve refund'],['rejected','Reject objection']])+
        field('Approved refund (%)','rate','number',Math.min(40,Math.floor(limit*1000)/1000),'required min="0" max="'+Math.floor(limit*1000)/1000+'" step=".001"')+
        '<div class="notice" id="refund-preview" role="status"></div>'+text('Decision note','response','','required maxlength="400"'),'Record decision'));
    updateObjection(qs('#modal form'));
}
export function updateObjection(form) {
    const data=values(form),row=get('financial_objections',data.objection_id),booking=row&&get('bookings',row.booking_id);
    if(!booking)return;
    const node=qs('#refund-preview',form);
    form.elements.rate.disabled=data.decision==='rejected';
    if(data.decision==='rejected'){node.textContent='No refund will be issued.';return;}
    const result=refundBreakdown(booking,Number(data.rate),previousRefunds(booking));
    if(result.error){node.textContent=result.error;return;}
    node.innerHTML=`Tourist receives <strong>${money(result.refund)}</strong><br>Provider deduction ${money(result.provider)} · Platform deduction ${money(result.platform)}<br>Remaining provider earnings ${money(result.remainingProvider)} · Remaining platform earnings ${money(result.remainingPlatform)}`;
}
export function adminAction(action,key,refresh) {
    if(!allowed())return;
    if(action==='admin-page'){filters.page=Number(key);refresh(true);return;}
    if(action==='admin-user') {
        const row=get('users',key);
        if(!row)return;
        return modal(person(row),`<p>${esc(row.email)} · ${esc(words(row.role))} · ${badge(row.status)}</p>`+
            (row.id===state.currentUser?'':actionForm('admin-user-state',hidden('user_id',row.id)+hidden('status',row.status==='suspended'?'active':'suspended')+'<p>Confirm the account status change.</p>',row.status==='suspended'?'Restore account':'Suspend account')));
    }
    if(action==='admin-provider') {
        const row=provider(key);
        if(!row)return;
        const owner=get('users',row.user_id);
        return modal(row.business_name,`<p>${badge(row.verification_status)} · ${esc(words(row.provider_type))} · ${esc(row.governorate)}</p><p>${esc(row.description||'Sample provider profile')}</p><p>Applicant · ${esc(owner?.email||'Seeded record')}</p><p>License · ${esc(row.license_number||'On file')}</p>${button('Preview license','license-preview',row.id)}
        ${row.verification_status==='pending'?'<hr>'+actionForm('admin-provider-decision',hidden('provider_id',row.id)+select('Decision','decision',[['approved','Approve'],['rejected','Reject']])+text('Review note','reason','','maxlength="400"'),'Record decision'):row.rejection_reason?`<p>${esc(row.rejection_reason)}</p>`:''}
        ${row.verification_status==='approved'&&owner&&owner.id!==state.currentUser?'<hr>'+actionForm('admin-user-state',hidden('user_id',owner.id)+hidden('status',owner.status==='suspended'?'active':'suspended')+'<p>Update access for the provider account.</p>',owner.status==='suspended'?'Restore provider':'Suspend provider'):''}`);
    }
    if(action==='license-preview')return licensePreview(key);
    if(action==='review-objection') {
        const row=get('financial_objections',key);
        if(row)return objectionModal(row);
    }
    if(action==='admin-category') {
        const row=key==='new'?{}:get('categories',key);
        if(row)return modal(key==='new'?'Add category':'Edit category',actionForm('admin-category',hidden('category_id',key)+field('Name','name','text',row.name,'required maxlength="50"')+
            select('Category type','type',['destination','provider','service'],row.type,row.id?'disabled':'')+text('Description','description',row.description,'maxlength="400"')+
            field('Commission percentage','commission_rate','number',row.commission_rate||0,'required min="0" max="100" step=".001"')+select('Status','is_active',[[1,'Active'],[0,'Inactive']],row.is_active===false?0:1)));
    }
    if(action==='admin-destination') {
        const row=key==='new'?{}:get('destinations',key);
        if(!row)return;
        const cats=state.categories.filter(row=>row.type==='destination'&&row.is_active);
        const gallery=state.media.filter(image=>image.destination_id===key);
        return modal(key==='new'?'Add destination':'Edit destination',actionForm('admin-destination',hidden('destination_id',key)+field('Name','name','text',row.name,'required maxlength="80"')+
            field('Governorate','governorate','text',row.governorate,'required maxlength="45"')+select('Category','category_id',cats.map(cat=>[cat.id,cat.name]),row.category_id||cats.find(cat=>cat.name===row.category)?.id,'required')+
            field('Tagline','tagline','text',row.tagline,'required maxlength="90"')+text('Description','description',row.description,'required maxlength="600"')+text('Historical background','history',row.history,'required maxlength="900"')+
            field('Famous attractions','famous_for','text',row.famous_for,'maxlength="200"')+field('Visiting hours','hours','text',row.hours,'maxlength="200"')+field('Entry fee (JOD)','entry_fee','number',row.entry_fee||0,'required min="0" step=".001"')+
            field('Suggested time (minutes)','recommended_duration','number',row.recommended_duration||120,'required min="15"')+field('Latitude','latitude','number',row.latitude||31,'required min="29" max="34" step=".0001"')+
            field('Longitude','longitude','number',row.longitude||36,'required min="34" max="40" step=".0001"')+select('Primary image','image',allAssets,row.image)+select('Gallery image','gallery',allAssets,gallery[0]?.image_path)+select('Status','is_active',[[1,'Active'],[0,'Inactive']],row.is_active===false?0:1)));
    }
    if(action==='admin-service') {
        const row=service(key);
        if(row)return modal(row.name,`<p>${esc(provider(row.provider_id)?.business_name)} · ${money(row.price)} · ${badge(row.status)}</p><p>${esc(row.description)}</p>`+actionForm('admin-service',hidden('service_id',key)+select('Listing status','status',['active','inactive'],row.status),'Confirm listing status'));
    }
    if(action==='moderate') {
        const [kind,recordId]=key.split(':');
        const row=['posts','reviews'].includes(kind)&&get(kind,recordId);
        if(row)return modal('Moderation decision',`<p class="post-text">${esc(row.content||row.comment)}</p><p>${badge(row.status)}</p>`+actionForm('admin-moderate',hidden('kind',kind)+hidden('record_id',recordId)+select('Visibility','status',[['published','Publish'],['hidden','Hide']],row.status),'Confirm moderation'));
    }
}
export function adminForm(name,form,refresh) {
    if(!allowed())return error(form,'An administrator account is required.');
    const data=values(form);
    if(name==='admin-filter'){filters={...data,page:1};refresh();return;}
    if(name==='admin-user-state') {
        const row=get('users',data.user_id);
        if(!row||row.id===state.currentUser||!['suspended','active'].includes(data.status))return error(form,'This account cannot be updated.');
        row.status=data.status;
    }
    if(name==='admin-provider-decision') {
        const row=provider(data.provider_id);
        if(!row||row.verification_status!=='pending')return error(form,'This application has already been reviewed.');
        if(data.decision==='rejected'&&!data.reason.trim())return error(form,'Enter a rejection reason.');
        Object.assign(row,{verification_status:data.decision,rejection_reason:data.decision==='rejected'?data.reason:null,reviewed_by:state.currentUser,reviewed_at:timestamp()});
        if(data.decision==='approved') {
            const applicant=get('users',row.user_id);
            if(applicant)applicant.role='provider';
        }
        notify('Provider application '+data.decision,data.reason||'Review completed.','/provider/'+(data.decision==='approved'?'overview':'rejected'),row.user_id);
    }
    if(name==='admin-category') {
        const row=get('categories',data.category_id);
        if(!data.name.trim())return error(form,'Enter a category name.');
        const type=row?.type||data.type;
        if(state.categories.some(item=>item.id!==row?.id&&item.type===type&&item.name.toLowerCase()===data.name.trim().toLowerCase()))return error(form,'That category name is already used.');
        const changes={name:data.name.trim(),description:data.description,type,commission_rate:Number(data.commission_rate),is_active:data.is_active==='1'};
        if(row)Object.assign(row,changes);else state.categories.push({id:id(),...changes});
    }
    if(name==='admin-destination') {
        const {destination_id,gallery,...fields}=data,row=get('destinations',destination_id),cat=get('categories',data.category_id);
        if(!cat||cat.type!=='destination'||[data.name,data.description,data.governorate,data.history,data.tagline].some(value=>!value.trim()))return error(form,'Complete the required destination fields.');
        const updates={...fields,category:cat.name,is_active:fields.is_active==='1',entry_fee:Number(fields.entry_fee),recommended_duration:Number(fields.recommended_duration),latitude:Number(fields.latitude),longitude:Number(fields.longitude)};
        const key=row?.id||id();
        if(row)Object.assign(row,updates);else state.destinations.push({id:key,created_by:state.currentUser,...updates});
        state.media=state.media.filter(item=>item.destination_id!==key);
        if(gallery)state.media.push({id:id(),destination_id:key,image_path:gallery,is_primary:false,sort_order:1});
    }
    if(name==='admin-service') {
        const row=service(data.service_id);
        if(!row)return error(form,'Service unavailable.');
        row.status=data.status;
    }
    if(name==='admin-objection') {
        const row=get('financial_objections',data.objection_id);
        if(!row||!data.response.trim())return error(form,'Enter a decision note.');
        const result=resolveObjection(row,data.decision,Number(data.rate||0),data.response);
        if(result.error)return error(form,result.error);
    }
    if(name==='admin-moderate') {
        const row=['posts','reviews'].includes(data.kind)&&get(data.kind,data.record_id);
        if(!row)return error(form,'This record is unavailable.');
        row.status=data.status;
    }
    save();closeModal();refresh();toast('Decision saved.');
}
