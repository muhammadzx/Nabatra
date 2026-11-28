import {state,id,get,save,user,provider,destination,timestamp} from './store.js';
import {esc,img,link,button,empty,badge,heading,actionForm,field,select,text,check,values,error,toast,modal,closeModal,when} from './ui.js';

let filter='';
const types=[['experience','Experience'],['question','Question'],['discussion','Discussion']];
const actor=()=>state.currentUser||state.guestToken;
const displayName=()=>{const profile=user();return profile?profile.first_name+' '+profile.last_name:'Guest traveler';};
const hidden=(name,value)=>`<input type="hidden" name="${name}" value="${esc(value)}">`;
const myProvider=()=>state.provider_profiles.find(row=>row.user_id===state.currentUser&&row.verification_status==='approved');
const media=post=>[...(post.images||[]),...state.media.filter(row=>row.post_id===post.id).map(row=>row.image_path)];
const approved=post=>post.status==='published'&&(!post.provider_id||provider(post.provider_id)?.verification_status==='approved');
function postNode(post,depth=0) {
    const company=provider(post.provider_id);
    const place=destination(post.destination_id);
    const children=state.posts.filter(row=>row.parent_id===post.id&&approved(row));
    const count=state.reactions.filter(row=>row.post_id===post.id).length;
    const active=state.reactions.some(row=>row.post_id===post.id&&row.user_id===actor());
    return `<article class="${depth?'comment':'panel'}"><div class="post-meta">${button(post.author,'community-profile',post.id)}
    ${company?badge('Verified provider'):''}${depth?'':badge(post.post_type)}${post.created_at?`<small>${esc(when(post.created_at))}</small>`:''}</div>
    <p class="post-text">${esc(post.content)}</p>${place?`<a class="text-link" href="/destinations/${esc(place.id)}">${esc(place.name)}</a>`:''}
    ${media(post).length?`<div class="gallery">${media(post).map(name=>img(name,'Travel illustration')).join('')}</div>`:''}
    <div class="actions" style="margin-block:.65rem"><button type="button" class="btn secondary" data-action="reaction" data-key="${esc(post.id)}" aria-pressed="${active}">Helpful · ${count}</button>${depth<2?button(depth?'Reply':'Comment','community-reply',post.id):''}</div>
    ${children.map(row=>postNode(row,depth+1)).join('')}</article>`;
}
export function communityPage(detail) {
    const company=myProvider();
    const posts=state.posts.filter(row=>!row.parent_id&&approved(row)&&(!filter||row.post_type===filter));
    const single=detail&&get('posts',detail);
    if(detail)return heading('Community','Conversation')+link('Back to community','/community')+(single&&approved(single)?postNode(single):empty('This conversation is unavailable.'));
    return `${heading('Travel community','Good advice travels','Ask a question, share a moment from the trail or find a recommendation from people exploring Jordan.')}
    <div class="split"><div class="stack">
    <section class="panel"><h2>Start a conversation</h2>${actionForm('community-post',select('Post type','post_type',[...types,...(company?[['promotional','Provider promotion']]:[])])+select('Destination','destination_id',[[ '', 'No destination'],...state.destinations.filter(row=>row.is_active).map(row=>[row.id,row.name])])+text('What would you like to share?','content','','required maxlength="1000"')+'<fieldset><legend>Attach sample illustrations</legend><div class="checks">'+[['Petra','hero.webp'],['Wadi Rum','rum.webp'],['Dead Sea','sea.webp']].map(([label,file])=>check(label,'image-'+file)).join('')+'</div></fieldset>','Publish post')}</section>
    <div class="tabs" aria-label="Filter conversations">${[['','All'],...types,['promotional','Promotions']].map(([key,label])=>button(label,'community-filter',key,filter===key?'primary':'secondary')).join('')}</div>
    ${posts.map(row=>postNode(row)).join('')||empty('No conversations match this filter.')}</div>
    <aside class="panel stack"><h2>Explore by destination</h2>${state.destinations.filter(row=>row.is_active).slice(0,6).map(row=>`<a class="text-link" href="/destinations/${esc(row.id)}">${esc(row.name)}</a>`).join('')}
    <hr><h3>Posting guidelines</h3><p>Share firsthand travel tips and keep replies focused on the experience. Verified businesses and guides can submit promotions for review.</p>${link('Explore experiences','/marketplace')}</aside></div>`;
}
export function communityAction(action,key,refresh) {
    if(action==='community-filter'){filter=key;refresh();return;}
    const post=get('posts',key);
    if(!post||!approved(post)) return;
    if(action==='reaction') {
        const existing=state.reactions.find(row=>row.post_id===key&&row.user_id===actor());
        if(existing)state.reactions=state.reactions.filter(row=>row.id!==existing.id);
        else state.reactions.push({id:id(),post_id:key,user_id:actor(),reaction_type:'helpful',created_at:timestamp()});
        save();refresh();document.querySelector('[data-action="reaction"][data-key="'+key+'"]')?.focus();
    }
    if(action==='community-reply') modal(post.parent_id?'Reply to '+post.author:'Comment on this post',actionForm('community-post',hidden('parent_id',key)+text('Message','content','','required maxlength="1000"'),'Publish'));
    if(action==='community-profile') {
        const company=provider(post.provider_id);
        modal(post.author,company?`<p>${badge('Verified provider')} · ${esc(company.governorate)}</p><p>${esc(company.description||company.business_name)}</p><div class="actions">${state.services.filter(row=>row.provider_id===company.id&&row.status==='active').map(row=>link(row.name,'/marketplace/'+row.id)).join('')}</div>`:'<p>Jordan Smart Tourism community member.</p>');
    }
}
export function communityForm(form,refresh) {
    const data=values(form),company=myProvider(),parent=data.parent_id&&get('posts',data.parent_id);
    if(!data.content.trim()) return error(form,'Enter a message.');
    if(data.parent_id&&!parent) return error(form,'The original post is unavailable.');
    const promo=data.post_type==='promotional';
    if(promo&&!company) return error(form,'A verified provider is required.');
    const post={id:id(),user_id:actor(),author:promo?company.business_name:displayName(),post_type:parent?'discussion':data.post_type,
        parent_id:parent?.id||null,provider_id:promo?company.id:null,destination_id:data.destination_id||null,
        content:data.content.trim(),status:promo?'pending':'published',created_at:timestamp()};
    state.posts.unshift(post);
    for(const [index,name] of ['hero.webp','rum.webp','sea.webp'].entries()) if(data['image-'+name]) {
        state.media.push({id:id(),post_id:post.id,image_path:name,sort_order:index,is_primary:index===0,created_at:timestamp()});
    }
    save();if(parent)closeModal();refresh();toast(promo?'Promotion submitted for moderation.':'Published.');
}
