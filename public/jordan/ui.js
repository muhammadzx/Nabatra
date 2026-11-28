import {destination,photo} from './store.js';

export const qs = (selector, root=document) => root.querySelector(selector);
export const all = (selector, root=document) => [...root.querySelectorAll(selector)];
export const esc = value => String(value ?? '').replace(/[&<>"']/g,char=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[char]));
export const money = value => new Intl.NumberFormat('en-JO',{style:'currency',currency:'JOD',minimumFractionDigits:2,maximumFractionDigits:3}).format(Number(value)||0);
export const words = value => String(value ?? '').replaceAll('_',' ').replace(/\b\w/g,letter=>letter.toUpperCase());
export const when = value => value ? new Date(value).toLocaleString('en-GB',{dateStyle:'medium',timeStyle:'short'}) : '—';
export const img = (name,alt='',cls='') => /^[a-z0-9-]+\.(webp|jpg|png)$/i.test(name||'') ? `<img class="${esc(cls)}" src="/jordan/assets/${esc(name)}" alt="${esc(alt)}" loading="lazy" decoding="async">` : '';
export const imageFor = (item,cls='') => img(photo(item), destination(item.destination_id)?.name || item.name, cls);
export const button = (label, action, key='', style='secondary') => `<button class="btn ${style}" type="button" data-action="${esc(action)}" data-key="${esc(key)}">${esc(label)}</button>`;
export const link = (label, href, style='secondary') => `<a class="btn ${style}" href="${esc(href)}">${esc(label)}</a>`;
export const badge = (value,style='') => `<span class="badge ${style}">${esc(words(value))}</span>`;
export const empty = message => `<p class="empty">${esc(message)}</p>`;
export const option = (value,label,current='') => `<option value="${esc(value)}"${String(value)===String(current)?' selected':''}>${esc(label)}</option>`;
export const select = (label,name,choices,current='',extra='') => `<label>${esc(label)}<select name="${esc(name)}" ${extra}>${choices.map(c=>Array.isArray(c)?option(c[0],c[1],current):option(c,c,current)).join('')}</select></label>`;
export const field = (label,name,type='text',value='',extra='') => `<label>${esc(label)}<input name="${esc(name)}" type="${esc(type)}" value="${esc(value)}" ${extra}></label>`;
export const text = (label,name,value='',extra='') => `<label>${esc(label)}<textarea name="${esc(name)}" ${extra}>${esc(value)}</textarea></label>`;
export const check = (label,name,value=false) => `<label><input type="checkbox" name="${esc(name)}"${value?' checked':''}> ${esc(label)}</label>`;
export const heading = (kicker,title,description='') => `<p class="kicker">${esc(kicker)}</p><h1>${esc(title)}</h1>${description?`<p class="lead">${esc(description)}</p>`:''}`;
export const crumb = (label,url) => `<nav class="crumb" aria-label="Breadcrumb"><a href="/">Home</a><span aria-hidden="true">/</span><a href="${esc(url)}">${esc(label)}</a></nav>`;
export const values = form => Object.fromEntries(new FormData(form));
export const actionForm = (name,content,label='Save changes') => `<form data-form="${name}" class="stack">${content}<div class="error-msg" role="alert" hidden></div><div><button class="btn">${esc(label)}</button></div></form>`;
export function error(form,message) {
    const node=qs('.error-msg',form);
    if(node){node.hidden=false;node.textContent=message;}
}
export const metric = (label,value) => `<article class="panel"><span class="muted">${esc(label)}</span><strong class="metric">${esc(value)}</strong></article>`;
let toastTimer;
export function toast(message) {
    const node=qs('#toast');
    node.textContent=message;
    clearTimeout(toastTimer);
    toastTimer=setTimeout(()=>node.textContent='',4300);
}
export function modal(title,body) {
    const dialog=qs('#modal');
    qs('#modal-content').innerHTML=`<h2 id="dialog-title">${esc(title)}</h2>${body}`;
    if(!dialog.open) dialog.showModal();
}
export function closeModal() { qs('#modal').close(); }
export const chart = (label, rows) => {
    const max=Math.max(1,...rows.map(row=>row[1]));
    return `<section class="panel" data-chart="${esc(JSON.stringify(rows))}"><h2>${esc(label)}</h2><div class="bar-chart">${rows.map(([name,value])=>`<div><span>${esc(name)}</span><i style="width:${Math.max(0,value)/max*100}%" aria-hidden="true"></i><strong>${esc(value)}</strong></div>`).join('')}</div></section>`;
};
export function table(headers,rows,caption='Results') {
    return rows.length ? `<div class="table-scroll" tabindex="0" role="region" aria-label="${esc(caption)}"><table class="data-table"><thead><tr>${headers.map(item=>`<th scope="col">${esc(item)}</th>`).join('')}</tr></thead><tbody>${rows.map(row=>`<tr>${row.map(cell=>`<td>${cell}</td>`).join('')}</tr>`).join('')}</tbody></table></div>` : empty('There are no records to show.');
}
export function map(places) {
    const markers=places.map((place,index)=>{
        const x=(place.longitude-34.8)*90+33;
        const y=(32.8-place.latitude)*95+22;
        const offsets={ajloun:[-10,-10,'end'],jerash:[10,-6,'start'],amman:[10,4,'start'],'dead-sea':[-10,5,'end'],dana:[10,4,'start'],petra:[-10,4,'end'],aqaba:[-10,13,'end'],'wadi-rum':[10,3,'start']};
        const [dx,dy,anchor]=offsets[place.id]||[10,index%2?6:-6,'start'];
        return `<a href="/destinations/${esc(place.id)}" aria-label="${esc(place.name)}"><circle cx="${x}" cy="${y}" r="6" fill="#254d40" stroke="#fff" stroke-width="2"/><text x="${x+dx}" y="${y+dy}" text-anchor="${anchor}" fill="#202825" font-size="11" font-weight="700">${esc(place.name)}</text></a>`;
    }).join('');
    return `<svg class="geo-map" viewBox="0 0 320 380" role="group" aria-label="Schematic map of Jordan, north at top"><rect width="320" height="380" rx="12" fill="#eee8da"/><path d="M106 65 132 58 176 77 203 73 287 117 250 175 184 203 154 244 113 315 51 351 44 322 57 280 59 241 70 203 66 172 81 139 87 102Z" fill="#dcc6a5" stroke="#9d7d61"/><path d="M75 107q-9 24-5 44l-9 25q-4-37 3-65Z" fill="#739d9c"/><text x="18" y="28" fill="#254d40" font-size="12" font-weight="700">N ↑</text>${markers}</svg>`;
}
