import {state,user,get,save,id,notify,dateIn,service,provider,destination,timestamp} from './store.js';
import {bookingStatus,settlementStatus} from './commerce.js';
import {bookingTable} from './booking.js';
import {dashboardLayout,notificationsPage,settingsPage} from './account.js';
import {qs,esc,when,money,words,heading,link,button,badge,empty,metric,chart,table,field,select,text,check,actionForm,values,error,toast,modal,closeModal} from './ui.js';

const nav=[['overview','Overview'],['profile','Profile and license'],['services','Services'],['resources','Resources'],['coverage','Guide coverage'],['availability','Availability'],['calendar','Booking calendar'],['bookings','Bookings'],['reviews','Reviews'],['wallet','Wallet and earnings'],['notifications','Notifications'],['settings','Settings']];
const hidden=(name,value)=>`<input type="hidden" name="${name}" value="${esc(value)}">`;
const mine=()=>state.provider_profiles.find(row=>row.user_id===state.currentUser);
const myServices=company=>state.services.filter(row=>row.provider_id===company.id);
const myBookings=company=>state.bookings.filter(row=>service(row.service_id)?.provider_id===company.id);
const directions=['Sunday','Monday','Tuesday','Wednesday','Thursday','Friday','Saturday'];
const govs=[...new Set(state.destinations.map(row=>row.governorate))];
const providerTypes=[['business','Tourism business'],['guide','Independent guide']];
const assets=[['','No image'],['hero.webp','Petra'],['rum.webp','Wadi Rum'],['sea.webp','Dead Sea'],['terrain.webp','Illustrative terrain']];
let period=dateIn().slice(0,7);

function application(status) {
    const company=mine();
    if(status==='pending'||company?.verification_status==='pending')return heading('Provider registration','Application pending','An administrator will review the application and the license details.')+link('Open admin demo sign-in','/account/login');
    if(status==='rejected' || (company?.verification_status==='rejected' && !['business','guide','apply'].includes(status))) {
        return heading('Provider registration','Application rejected',company?.rejection_reason||'The application did not pass review.')+link('Prepare a new application','/provider/apply');
    }
    if(company?.verification_status==='approved')return heading('Provider registration','Provider profile already active','Each provider profile covers one establishment or one independent guide.')+link('Open workspace','/provider');
    return `${heading('Join the marketplace','Become a provider','List one tourism establishment or register as an independent guide. Applications are reviewed by an administrator.')}
    <div class="split"><section class="panel"><h2>Provider type</h2><div class="actions">${link('Tourism business','/provider/business',status==='business'?'primary':'secondary')}${link('Independent guide','/provider/guide',status==='guide'?'primary':'secondary')}</div><p>Use sample information and a demonstration license only.</p>${!user()?link('Sign in as a tourist first','/account/login?next='+encodeURIComponent('/provider/'+(status||'apply'))):''}</section>
    ${['business','guide'].includes(status)&&user()?`<section class="panel"><h2>${status==='guide'?'Independent guide application':'Business application'}</h2>${actionForm('provider-apply',hidden('provider_type',status)+field(status==='guide'?'Professional name':'Establishment name','business_name','text',company?.business_name||'','required maxlength="90"')+select('Governorate','governorate',govs,company?.governorate)+
    (status==='guide'?field('Years of experience','experience_years','number',company?.experience_years||0,'required min="0" max="80"'):select('Business category','category_id',[['stays','Accommodation'],['dining','Restaurant'],['activities','Activity operator']],company?.category_id))+
    text('Description','description',company?.description||'','required maxlength="500"')+field('Sample license number','license_number','text',company?.license_number||'','required maxlength="50" placeholder="DEMO-JO-100"')+field('License expiration','license_expiry_date','date',company?.license_expiry_date||dateIn(365),'required min="'+dateIn()+'"')+field('One demo license document','license','file','','required accept=".pdf,.png,.jpg,.jpeg"')+'<p class="muted">The demo records a sample license preview. The supplied file is validated in memory.</p>','Submit application')}</section>`:''}</div>`;
}
export function calendarPage(rows,company) {
    const [year,month]=period.split('-').map(Number);
    const first=new Date(year,month-1,1).getDay();
    const count=new Date(year,month,0).getDate();
    const days=Array.from({length:count},(_,i)=>{
        const date=period+'-'+String(i+1).padStart(2,'0');
        const bookings=rows.filter(row=>row.start_at.slice(0,10)===date&&bookingStatus(row)!=='cancelled');
        const override=state.availability.some(row=>row.provider_id===company?.id&&row.available_date===date&&row.is_active);
        return `<div class="${bookings.length||override?'marked':''}">${i+1}${bookings.length?`<br><small>${bookings.length} booked</small>`:''}${override?'<br><small>Override</small>':''}</div>`;
    });
    return `<section class="panel stack">${actionForm('calendar-period',field('Calendar month','month','month',period,'required'),'Show month')}
    <div class="calendar" aria-label="Booking calendar">${directions.map(label=>`<strong>${label.slice(0,3)}</strong>`).join('')}${'<span></span>'.repeat(first)}${days.join('')}</div></section>
    ${bookingTable(rows.filter(row=>row.start_at.startsWith(period)),'provider')}`;
}
export function providerWallet(company=null) {
    const bookings=company?myBookings(company):state.bookings;
    const ids=new Set(bookings.map(row=>row.id));
    const transactions=state.financial_transactions.filter(row=>ids.has(row.booking_id));
    const sum=(rows,filter)=>rows.filter(filter).reduce((a,row)=>a+row.amount,0);
    const total=bookings.reduce((value,row)=>value+row.total_price,0);
    const adjusted=booking=>booking.provider_amount-sum(transactions,row=>row.booking_id===booking.id&&row.transaction_type==='refund_adjustment'&&row.source_party==='provider');
    const earning=status=>bookings.filter(row=>settlementStatus(row)===status).reduce((value,row)=>value+adjusted(row),0);
    const refund=sum(transactions,row=>row.transaction_type==='refund_adjustment'&&row.source_party==='provider');
    const compensation=sum(transactions,row=>row.transaction_type==='compensation');
    const penalties=sum(transactions,row=>row.transaction_type==='cancellation_penalty');
    const outstanding=sum(transactions,row=>row.status==='outstanding');
    const recovery=sum(transactions,row=>row.transaction_type==='penalty_recovery');
    return `<p class="notice">Informational wallet in JOD. Standalone bookings settle 30 days after service completion. Full-trip bookings settle 30 days after the trip ends. Disputed earnings stay frozen pending resolution and settlement eligibility.</p>
    <div class="grid">${[['Gross booking revenue',total],['Platform commission',bookings.reduce((a,row)=>a+row.commission_amount,0)],['Pending earnings',earning('pending')],['Settled earnings',earning('settled')],['Frozen earnings',earning('frozen')],['Refund deductions',refund],['Traveler cancellation penalties',penalties],['Compensation liabilities',compensation],['Outstanding penalties',outstanding],['Future earnings deductions',Math.max(0,outstanding-recovery)]].map(([label,value])=>metric(label,money(value))).join('')}</div>
    <section class="panel"><h2>Settlement schedule</h2>${table(['Service','Provider amount','Settlement due','Status'],bookings.map(row=>[esc(row.service_name),money(adjusted(row)),esc(when(row.settlement_due_at)),badge(settlementStatus(row))]),'Settlement schedule')}</section>
    <section class="panel"><h2>Financial transactions</h2>${table(['Reference','Type','From','To','Amount','Status'],transactions.map(row=>[esc(row.reference||row.id.slice(0,8)),esc(words(row.transaction_type)),esc(words(row.source_party)),esc(words(row.beneficiary_party)),money(row.amount),badge(row.status)]),'Provider financial transactions')}</section>`;
}

export function providerPage(detail) {
    if(['apply','business','guide','pending','rejected'].includes(detail)) return application(detail);
    if(user()?.role!=='provider')return heading('Provider workspace','Sign in as a provider','Use the business or independent guide demo to manage services and view bookings.')+`<div class="actions">${link('Demo sign-in','/account/login','primary')}${link('Become a provider','/provider/apply')}</div>`;
    const company=mine();
    if(company?.verification_status==='pending')return application('pending');
    if(company?.verification_status==='rejected')return application('rejected');
    if(!company)return application('apply');
    const links=nav.filter(([key])=>key!=='coverage'||company.provider_type==='guide');
    const tab=links.some(([key])=>key===detail)?detail:'overview';
    const services=myServices(company),bookings=myBookings(company),serviceIds=new Set(services.map(row=>row.id));
    let content=heading(company.business_name,links.find(([key])=>key===tab)[1],tab==='overview'?'Manage your tourism listings, bookings and availability.':'');
    if(tab==='overview') {
        content+=`<div class="grid">${metric('Published services',services.filter(row=>row.status==='active').length)}${metric('Upcoming bookings',bookings.filter(row=>bookingStatus(row)==='confirmed').length)}${metric('Completed bookings',bookings.filter(row=>bookingStatus(row)==='completed').length)}</div>
        <div class="grid">${chart('Bookings by service',services.map(row=>[row.name,bookings.filter(booking=>booking.service_id===row.id).length]))}
        ${chart('Booking revenue and earnings', [['Gross JOD',bookings.reduce((a,row)=>a+row.total_price,0)],['Provider JOD',bookings.reduce((a,row)=>a+row.provider_amount,0)]])}
        ${chart('Listing ratings',services.map(row=>[row.name,row.rating||0]))}</div>`;
    }
    if(tab==='profile')content+=`<section class="panel sheet"><p>${badge(company.verification_status)} · ${esc(words(company.provider_type))}</p><p>License ${esc(company.license_number||'Sample license on file')}${company.license_expiry_date?' · expires '+esc(company.license_expiry_date):''}</p>${button('Preview license','license-preview',company.id)}<hr>${actionForm('provider-profile',field('Public name','business_name','text',company.business_name,'required maxlength="90"')+select('Governorate','governorate',govs,company.governorate)+text('Description','description',company.description||'','maxlength="600"')+field('Website URL','website_url','url',company.website_url||'','placeholder="https://"')+(company.category_id==='dining'?field('External menu URL','menu_url','url',company.menu_url||'','placeholder="https://"'):'')+(company.provider_type==='guide'?field('Years of experience','experience_years','number',company.experience_years||0,'min="0" max="80"'):''))}</section>`;
    if(tab==='services')content+=`<div class="actions">${button('Add service','edit-service','new','primary')}</div>`+table(['Name','Type','Price','Capacity','Status',''],services.map(row=>[esc(row.name),esc(row.service_type),money(row.price)+' / '+esc(row.pricing_type),row.max_participants,badge(row.status),button('Edit','edit-service',row.id)]),'Provider services');
    if(tab==='resources') {
        const rows=state.service_resources.filter(row=>row.provider_id===company.id);
        content+=`<div class="actions">${company.provider_type==='guide'&&rows.length?'':button(company.provider_type==='guide'?'Add guide vehicle':'Add room, tent or table','edit-resource','new','primary')}</div>`+
            table(['Resource','Type','Service','Capacity','Price','Status',''],rows.map(row=>[esc(row.name),esc(words(row.resource_type)),esc(service(row.service_id)?.name||'Optional guide vehicle'),row.capacity,money(row.price),badge(row.status),button('Edit','edit-resource',row.id)]),'Service resources');
    }
    if(tab==='coverage') {
        const languages=['Arabic','English','French','German','Spanish','Italian','Turkish','Mandarin'];
        const selected=state.provider_languages.filter(row=>row.provider_id===company.id).map(row=>row.language_code);
        const places=state.provider_destinations.filter(row=>row.provider_id===company.id).map(row=>row.destination_id);
        content+=`<section class="panel">${actionForm('coverage','<fieldset><legend>Guide languages</legend><div class="checks">'+languages.map(label=>check(label,'lang-'+label,selected.includes(label))).join('')+'</div></fieldset><fieldset><legend>Covered destinations</legend><div class="checks">'+state.destinations.map(row=>check(row.name,'place-'+row.id,places.includes(row.id))).join('')+'</div></fieldset>')}</section>`;
    }
    if(tab==='availability') {
        const rows=state.availability.filter(rule=>serviceIds.has(rule.service_id));
        content+=`<div class="actions">${button('Add availability rule','edit-availability','new','primary')}</div>`+
            table(['Service','Resource','Recurrence or date','Hours','Capacity','Status',''],rows.map(row=>[esc(service(row.service_id)?.name),esc(get('service_resources',row.resource_id)?.name||'All resources'),esc(row.availability_type==='recurring'?directions[row.day_of_week]:row.available_date),esc(row.start_time+' – '+row.end_time),row.capacity,badge(!row.is_active?'inactive':row.is_available?'open':'blocked'),button('Edit','edit-availability',row.id)]),'Availability');
    }
    if(tab==='calendar')content+=calendarPage(bookings,company);
    if(tab==='bookings')content+=bookingTable(bookings,'provider');
    if(tab==='reviews')content+=table(['Service','Rating','Comment','Status'],state.reviews.filter(row=>bookings.some(booking=>booking.id===row.booking_id)).map(row=>[esc(get('bookings',row.booking_id)?.service_name),esc(row.rating+'/5'),esc(row.comment),badge(row.status)]),'Traveler reviews');
    if(tab==='wallet')content+=providerWallet(company);
    if(tab==='notifications')content+=notificationsPage();
    if(tab==='settings')content+=settingsPage();
    return dashboardLayout('provider','Provider workspace',tab,links,content);
}
export function licensePreview(key) {
    const company=provider(key);
    if(!company||!(user()?.role==='admin'||company.user_id===state.currentUser)) return;
    modal('Demonstration license',`<div class="panel"><p class="kicker">Sample tourism license</p><h3>${esc(company.business_name)}</h3><p>Reference · ${esc(company.license_number||'DEMO')}</p><p>Type · ${esc(words(company.provider_type))}</p><p>Expires · ${esc(company.license_expiry_date||'On file')}</p><p>Document · ${esc(company.license_path?'Sample license submitted':'Seeded demonstration record')}</p></div>`);
}
export function providerAction(action,key) {
    if(action==='license-preview')return licensePreview(key);
    const company=mine();
    if(user()?.role!=='provider'||!company||company.verification_status!=='approved')return;
    const services=myServices(company);
    if(action==='edit-service') {
        const item=key==='new'?{}:services.find(row=>row.id===key);
        if(!item) return;
        const types=company.provider_type==='guide'?['Guide']:company.category_id==='stays'?['Hotel','Camp','Guesthouse']:company.category_id==='dining'?['Restaurant']:['Activity'];
        return modal(key==='new'?'Add service':'Edit service',actionForm('provider-service',hidden('service_id',key)+field('Name','name','text',item.name,'required maxlength="90"')+
            select('Service type','service_type',types,item.service_type)+select('Destination','destination_id',state.destinations.filter(row=>row.is_active).map(row=>[row.id,row.name]),item.destination_id)+text('Description','description',item.description,'required maxlength="600"')+
            field('Price (JOD)','price','number',item.price??0,'required min="0" step=".001"')+select('Pricing unit','pricing_type',company.category_id==='stays'?['night']:company.category_id==='guides'?['day']:company.category_id==='dining'?['booking']:['person','group','booking'],item.pricing_type)+
            select('Availability model','booking_type',company.category_id==='stays'||company.category_id==='dining'?['resource']:company.category_id==='guides'?['full_day']:['appointment','capacity'],item.booking_type)+
            field('Maximum participants','max_participants','number',item.max_participants||4,'required min="1" max="100"')+field('Duration (minutes)','duration_minutes','number',item.duration_minutes||120,'required min="15" max="1440"')+
            text('Requirements','requirements',item.requirements,'maxlength="450"')+select('Status','status',['active','inactive'],item.status)+select('Sample gallery image','image',assets,item.image)));
    }
    if(action==='edit-resource') {
        const row=key==='new'?{}:state.service_resources.find(row=>row.id===key&&row.provider_id===company.id);
        if(!row)return;
        const guide=company.provider_type==='guide';
        if(!guide&&!services.length)return toast('Add a service before creating its resources.');
        return modal(key==='new'?'Add resource':'Edit resource',actionForm('provider-resource',hidden('resource_id',key)+field('Name','name','text',row.name,'required maxlength="90"')+
            select('Resource type','resource_type',guide?['vehicle']:company.category_id==='dining'?['table']:['room','tent'],row.resource_type)+
            (guide?field('Vehicle brand','vehicle_brand','text',row.vehicle_brand,'maxlength="40"')+field('Vehicle model','vehicle_model','text',row.vehicle_model,'maxlength="40"')+field('Vehicle year','vehicle_year','number',row.vehicle_year||'','min="1980" max="'+new Date().getFullYear()+'"')+field('Luggage capacity','luggage_capacity','number',row.luggage_capacity||0,'min="0"')+'<div class="checks">'+check('Air conditioning','has_air_conditioning',row.has_air_conditioning)+'</div>':select('Service','service_id',services.map(row=>[row.id,row.name]),row.service_id))+
            text('Resource description','description',row.description,'maxlength="350"')+
            (guide||company.category_id==='dining'?'':field('Beds','beds_count','number',row.beds_count||1,'min="1" max="20"'))+
            field('Capacity','capacity','number',row.capacity||2,'required min="1" max="100"')+field('Price (JOD)','price','number',row.price??0,'required min="0" step=".001"')+select('Status','status',['active','inactive'],row.status)));
    }
    if(action==='edit-availability') {
        const row=key==='new'?{}:state.availability.find(row=>row.id===key&&row.provider_id===company.id);
        if(!row||!services.length)return toast('Add a service before managing availability.');
        const resources=state.service_resources.filter(row=>row.provider_id===company.id);
        return modal(key==='new'?'Add availability rule':'Edit availability rule',actionForm('provider-availability',hidden('rule_id',key)+
            select('Service','service_id',services.map(row=>[row.id,row.name]),row.service_id)+select('Resource','resource_id',[[ '', 'All resources'],...resources.map(row=>[row.id,row.name])],row.resource_id||'')+
            select('Rule type','availability_type',[['recurring','Recurring'],['specific_date','Specific date']],row.availability_type)+
            select('Day of week (recurring)','day_of_week',directions.map((day,i)=>[i,day]),row.day_of_week??0)+field('Date (specific date)','available_date','date',row.available_date||dateIn(1))+
            field('Start time','start_time','time',row.start_time||'09:00','required')+field('End time','end_time','time',row.end_time||'17:00','required')+
            field('Capacity','capacity','number',row.capacity||4,'required min="1" max="100"')+select('Availability','is_available',[[1,'Open'],[0,'Blocked']],row.is_available===false?0:1)+select('Rule status','is_active',[[1,'Active'],[0,'Inactive']],row.is_active===false?0:1)));
    }
}
export function providerForm(name,form,refresh) {
    const data=values(form),company=mine();
    if(name==='provider-apply') {
        if(!user()||user().role==='admin'||company?.verification_status==='pending'||company?.verification_status==='approved')return error(form,'This account cannot submit another application.');
        const license=form.elements.license.files[0];
        if(!license||license.size>5*1024*1024||!/\.(pdf|png|jpe?g)$/i.test(license.name))return error(form,'Choose one PDF or image under 5 MB.');
        if(!data.business_name.trim()||!data.license_number.trim()||!data.description.trim())return error(form,'Complete the required application fields.');
        const {license:ignored,...fields}=data;
        const profile={...fields,id:company?.id||id(),user_id:state.currentUser,category_id:data.provider_type==='guide'?'guides':data.category_id,
            license_path:'demo-license',verification_status:'pending',rejection_reason:null,created_at:timestamp()};
        if(company)Object.assign(company,profile);else state.provider_profiles.push(profile);
        save();location.href='/provider/pending';return;
    }
    if(!company || user()?.role!=='provider'||company.verification_status!=='approved')return error(form,'An approved provider account is required.');
    if(name==='calendar-period') {period=data.month;refresh();return;}
    if(name==='provider-profile') {
        if(!data.business_name.trim())return error(form,'Enter a public name.');
        if([data.website_url,data.menu_url].some(value=>value&&!/^https:\/\//i.test(value)))return error(form,'Use an HTTPS URL.');
        Object.assign(company,data);
    }
    if(name==='coverage') {
        state.provider_languages=state.provider_languages.filter(row=>row.provider_id!==company.id);
        state.provider_destinations=state.provider_destinations.filter(row=>row.provider_id!==company.id);
        for(const key of Object.keys(data)) {
            if(key.startsWith('lang-'))state.provider_languages.push({id:id(),provider_id:company.id,language_code:key.slice(5)});
            if(key.startsWith('place-'))state.provider_destinations.push({id:id(),provider_id:company.id,destination_id:key.slice(6)});
        }
    }
    if(name==='provider-service') {
        const {service_id,...fields}=data;
        const item=service_id==='new'?null:service(service_id);
        if(item&&item.provider_id!==company.id)return error(form,'This service is unavailable.');
        if(!data.name.trim()||!data.description.trim())return error(form,'Enter a name and description.');
        const row={...fields,id:item?.id||id(),provider_id:company.id,category_id:company.category_id,price:Number(fields.price),max_participants:Number(fields.max_participants),duration_minutes:Number(fields.duration_minutes),rating:item?.rating||0};
        if(item)Object.assign(item,row);else {
            state.services.push(row);
            directions.forEach((_,day_of_week)=>state.availability.push({id:id(),service_id:row.id,provider_id:company.id,destination_id:row.destination_id,resource_id:null,availability_type:'recurring',day_of_week,available_date:null,start_time:row.pricing_type==='night'?'15:00':row.booking_type==='full_day'?'08:00':'09:00',end_time:'20:00',capacity:row.max_participants,is_available:true,is_active:true}));
        }
    }
    if(name==='provider-resource') {
        const {resource_id,...fields}=data,existing=resource_id==='new'?null:get('service_resources',resource_id);
        if(!fields.name.trim())return error(form,'Enter a resource name.');
        if(existing&&existing.provider_id!==company.id)return error(form,'This resource is unavailable.');
        if(fields.service_id&&service(fields.service_id)?.provider_id!==company.id)return error(form,'Select one of your own services.');
        if(!existing&&company.provider_type==='guide'&&state.service_resources.some(row=>row.provider_id===company.id&&row.resource_type==='vehicle'))return error(form,'A guide can list one optional vehicle.');
        const row={...fields,id:existing?.id||id(),provider_id:company.id,service_id:fields.service_id||null,price:Number(fields.price),
            capacity:Number(fields.capacity),price_mode:fields.resource_type==='vehicle'?'adds':'replaces',has_air_conditioning:Boolean(fields.has_air_conditioning)};
        if(existing)Object.assign(existing,row);else state.service_resources.push(row);
    }
    if(name==='provider-availability') {
        const {rule_id,...fields}=data,existing=rule_id==='new'?null:get('availability',rule_id),item=service(fields.service_id),resource=get('service_resources',fields.resource_id);
        if(!item||item.provider_id!==company.id||(existing&&existing.provider_id!==company.id))return error(form,'This service is unavailable.');
        if(fields.resource_id&&(!resource||resource.provider_id!==company.id||(resource.service_id!==item.id&&resource.resource_type!=='vehicle')))return error(form,'Select a resource attached to this service.');
        if(fields.start_time>=fields.end_time||fields.availability_type==='specific_date'&&!fields.available_date)return error(form,'Set a date if required and ensure the end time is after the start time.');
        const row={...fields,id:existing?.id||id(),provider_id:company.id,destination_id:item.destination_id,resource_id:fields.resource_id||null,
            capacity:Number(fields.capacity),day_of_week:Number(fields.day_of_week),is_available:fields.is_available==='1',is_active:fields.is_active==='1'};
        if(existing)Object.assign(existing,row);else state.availability.push(row);
    }
    save();if(form.closest('dialog'))closeModal();refresh();toast('Changes saved.');
}
