import {state,user,login,id,save,get,seedExampleBookings,notify,timestamp} from './store.js';
import {bookingStatus} from './commerce.js';
import {bookingTable,paymentTable} from './booking.js';
import {placeCard,serviceCard} from './discovery.js';
import {esc,money,when,words,heading,link,button,empty,badge,field,text,select,actionForm,values,error,toast,modal,closeModal,table,metric} from './ui.js';

const nav=[['overview','Overview'],['trips','Saved trips'],['bookings','Bookings'],['favorites','Favorites'],['payments','Payments'],['invoices','Invoices'],['refunds','Refunds'],['objections','Financial objections'],['posts','Community posts'],['notifications','Notifications'],['settings','Account settings']];
const authPages=['login','register','forgot','reset'];
let bookingFilter='confirmed';
const nextPath=()=>{
    const value=new URLSearchParams(location.search).get('next')||'';
    return /^\/(?!\/)[a-zA-Z0-9/?&=_%-]*$/.test(value)?value:'';
};
const nextQuery=()=>nextPath()?'?next='+encodeURIComponent(nextPath()):'';
const authLink=(label,key)=>link(label,'/account/'+key+nextQuery());

export function authPage(detail='login') {
    const common=`<div class="tabs">${authLink('Sign in','login')}${authLink('Create tourist account','register')}${link('Become a provider','/provider/apply')}</div>`;
    if(detail==='forgot')return heading('Demo accounts','Forgot password','Enter an example email address to preview the recovery screen.')+common+`<section class="panel sheet">${actionForm('forgot',field('Email','email','email','demo@example.test','required maxlength="120"'),'Continue to simulated recovery')}</section>`;
    if(detail==='reset')return heading('Demo accounts','Reset password','Use a test value for the reset preview.')+common+`<section class="panel sheet">${actionForm('reset',field('Example password','password','password','','required minlength="8" maxlength="80" autocomplete="new-password"'),'Confirm demo reset')}</section>`;
    if(detail==='register')return heading('Demo accounts','Create a tourist account','Use a sample name and an example email address. Any guest itinerary will be added to the account.')+common+`<section class="panel sheet">${actionForm('register',field('First name','first_name','text','','required maxlength="40"')+field('Last name','last_name','text','','required maxlength="40"')+field('Example email','email','email','','required maxlength="120" placeholder="name@example.test"')+field('Example password','password','password','','required minlength="8" maxlength="80" autocomplete="new-password"'),'Create demo account')}</section>`;
    return `${heading('Demo accounts','Sign in to Jordan','Choose a sample role to explore the platform. Your guest itinerary will carry over when you enter a tourist account.')}
    ${common}<div class="split"><section class="panel"><h2>Demo sign-in</h2>${actionForm('login',select('Demo role','role',[['tourist','Tourist'],['operator','Business provider'],['guide-demo','Independent guide'],['admin','Administrator'],...state.users.filter(row=>!['tourist','operator','guide-demo','admin'].includes(row.id)).map(row=>[row.id,row.first_name+' '+row.last_name+' · '+words(row.role)])],'tourist'),'Enter demo account')}<p><a class="text-link" href="/account/forgot${nextQuery()}">Forgot password?</a></p></section><section class="panel"><h2>Explore an account</h2><p>Tourists can manage trips and bookings. Providers can maintain listings and availability. Administrators review applications and objections.</p></section></div>`;
}
export function dashboardLayout(type,label,detail,items,content) {
    return `<div class="dashboard"><aside class="panel" aria-label="${esc(label)} navigation"><strong>${esc(label)}</strong>${items.map(([key,title])=>`<a class="side-link" href="/${type}/${key}"${detail===key?' aria-current="page"':''}>${esc(title)}</a>`).join('')}<hr><a class="side-link" href="/account/login">Switch demo role</a>${button('Sign out','sign-out')}</aside><div class="dash-main stack">${content}</div></div>`;
}
export function notificationsPage() {
    const rows=state.notifications.filter(row=>row.user_id===state.currentUser);
    return `<div class="actions">${button('Mark all read','read-notifications')}</div>`+rows.map(row=>`<article class="panel"><h3>${esc(row.title)} ${row.read_at?'':badge('Unread')}</h3><p>${esc(row.message)}</p><small>${esc(when(row.created_at))}</small>${row.action_url?` <a class="text-link" href="${esc(row.action_url)}">View</a>`:''}</article>`).join('')+(rows.length?'':empty('You have no notifications.'));
}
export function settingsPage() {
    const profile=user();
    return `<div class="panel sheet">${actionForm('profile',field('First name','first_name','text',profile.first_name,'required maxlength="40"')+field('Last name','last_name','text',profile.last_name,'required maxlength="40"')+field('Country or region','nationality','text',profile.nationality||'','maxlength="60"'))}</div>`;
}
export function accountPage(detail) {
    const profile=user();
    if(authPages.includes(detail)||!profile) return authPage(authPages.includes(detail)?detail:'login');
    if(profile.role!=='tourist') return heading('Demo account','Welcome, '+profile.first_name)+link('Open workspace',profile.role==='admin'?'/admin':'/provider','primary')+' '+link('Switch demo role','/account/login');
    const tab=nav.some(([key])=>key===detail)?detail:'overview';
    const orders=state.booking_orders.filter(row=>row.user_id===profile.id);
    const orderIds=new Set(orders.map(row=>row.id));
    const bookings=state.bookings.filter(row=>orderIds.has(row.order_id));
    const trips=state.trips.filter(row=>row.user_id===profile.id);
    const payments=state.payments.filter(row=>orderIds.has(row.order_id));
    let content=heading('Traveler account',tab==='overview'?'Welcome, '+profile.first_name:nav.find(([key])=>key===tab)[1],tab==='overview'?'Manage your plans, bookings and travel preferences.':'');
    if(tab==='overview')content+=`<div class="grid">${metric('Upcoming bookings',bookings.filter(row=>bookingStatus(row)==='confirmed').length)}${metric('Saved trips',trips.length)}${metric('Unread notifications',state.notifications.filter(row=>row.user_id===profile.id&&!row.read_at).length)}</div>
    <section class="panel"><h2>Upcoming bookings</h2>${bookingTable(bookings.filter(row=>bookingStatus(row)==='confirmed'))}</section><section class="panel"><h2>Upcoming trips</h2>${trips.filter(row=>row.end_date>=new Date().toISOString().slice(0,10)).map(row=>`<p><a class="text-link" href="/planner/${esc(row.id)}">${esc(row.title)}</a> · ${esc(row.start_date)}</p>`).join('')||empty('No upcoming trips.')}</section><div class="actions">${link('Plan a trip','/planner/new','primary')}${link('Become a provider','/provider/apply')}</div>`;
    if(tab==='trips')content+=`<div class="actions">${link('New trip','/planner/new','primary')}</div>`+table(['Trip','Dates','Travelers','Status',''],trips.map(row=>[esc(row.title),esc(row.start_date+' to '+row.end_date),row.travelers_count,badge(row.status),link('Open','/planner/'+row.id)]),'Saved trips');
    if(tab==='bookings')content+=`<div class="tabs">${[['confirmed','Upcoming'],['completed','Previous'],['cancelled','Cancelled']].map(([key,label])=>button(label,'booking-filter',key,key===bookingFilter?'primary':'secondary')).join('')}</div>`+bookingTable(bookings.filter(row=>bookingStatus(row)===bookingFilter));
    if(tab==='favorites') {
        const favorites=state.favorites.filter(row=>row.user_id===profile.id);
        content+=`<div class="grid">${favorites.map(row=>row.destination_id&&get('destinations',row.destination_id)?.is_active?placeCard(get('destinations',row.destination_id)):row.service_id&&get('services',row.service_id)?.status==='active'?serviceCard(get('services',row.service_id)):'').join('')||empty('Save a destination or experience to find it here.')}</div>`;
    }
    if(tab==='payments'||tab==='refunds')content+=paymentTable(payments.filter(row=>tab==='payments'||row.transaction_type!=='payment'));
    if(tab==='invoices')content+=table(['Invoice','Order','Amount',''],orders.map(row=>[esc(row.invoice_number),esc(row.order_number),money(row.total_amount),link('Open invoice','/checkout/'+row.id+'?view=invoice')]),'Invoices');
    if(tab==='objections')content+=table(['Service','Reason','Status','Refund','Decision'],state.financial_objections.filter(row=>row.user_id===profile.id).map(row=>[esc(get('bookings',row.booking_id)?.service_name),esc(row.reason),badge(row.status),money(row.approved_amount),esc(row.admin_response||'Awaiting review')]),'Financial objections');
    if(tab==='posts')content+=state.posts.filter(row=>row.user_id===profile.id && !row.parent_id).map(row=>`<article class="panel"><p>${esc(row.content)}</p>${badge(row.status)} ${row.status==='published'?link('View conversation','/community/'+row.id):''}</article>`).join('')||empty('Your community posts will appear here.');
    if(tab==='notifications')content+=notificationsPage();
    if(tab==='settings')content+=settingsPage()+link('Request provider access','/provider/apply');
    return dashboardLayout('account','Traveler account',tab,nav,content);
}
export function accountAction(action,key,refresh) {
    if(action==='sign-out'){state.currentUser=null;save();location.href='/account/login';}
    if(action==='booking-filter'){bookingFilter=key;refresh();}
    if(action==='read-notifications'){state.notifications.filter(row=>row.user_id===state.currentUser&&!row.read_at).forEach(row=>row.read_at=timestamp());save();refresh();toast('Notifications marked as read.');}
}
export function accountForm(name,form,refresh) {
    const data=values(form);
    if(name==='login') {
        if(data.role==='guide-demo'&&!get('users','guide-demo')) {
            state.users.push({id:'guide-demo',first_name:'Lina',last_name:'Haddad',role:'provider',status:'active',email:'guide@example.test'});
            get('provider_profiles','guide-lina').user_id='guide-demo';
        }
        if(!login(data.role))return error(form,'This demo account is suspended or unavailable.');
        seedExampleBookings();
        location.href=(user().role==='tourist'&&nextPath())||(user().role==='admin'?'/admin':user().role==='provider'?'/provider':'/account/overview');
    }
    if(name==='register') {
        if(!/^[^@]+@(?:example\.(?:test|com|org|net)|[^@]+\.test)$/i.test(data.email))return error(form,'Use a sample email such as traveler2@example.test.');
        if(state.users.some(row=>row.email.toLowerCase()===data.email.toLowerCase()))return error(form,'That demo email address is already in use.');
        const profile={id:id(),first_name:data.first_name.trim(),last_name:data.last_name.trim(),email:data.email,role:'tourist',status:'active'};
        if(!profile.first_name||!profile.last_name)return error(form,'Enter a first and last name.');
        state.users.push(profile);login(profile.id);notify('Welcome to Jordan','Start by saving a destination or building a trip.','/planner');save();location.href=nextPath()||'/account/overview';
    }
    if(name==='forgot')location.href='/account/reset'+nextQuery();
    if(name==='reset'){modal('Demo reset complete','<p>The simulated reset is complete.</p>'+authLink('Return to sign in','login'));}
    if(name==='profile'&&user()) {
        if(!data.first_name.trim()||!data.last_name.trim())return error(form,'Enter a first and last name.');
        Object.assign(user(),{first_name:data.first_name.trim(),last_name:data.last_name.trim(),nationality:data.nationality.trim()});save();refresh();toast('Profile updated.');
    }
}
