(()=>{
'use strict';
const lang=document.documentElement.lang==='de'?'de':'en';
const isDe=lang==='de';
const product=isDe?'/de/produkt/':'/en/product/';
const presentations='/'+lang+'/presentations/';
const roi='/'+lang+'/roi-calculator/';
const legal=isDe?'https://www.kickscale.com/legal':'https://www.kickscale.com/en/legal';
const home='/'+lang+'/';
function opposite(){
 const path=location.pathname;
 const named=path.match(/^\/(?:en|de)\/onboarding\/([a-z0-9][a-z0-9-]{0,62}-[a-f0-9]{40})\/?$/);
 if(named)return '/'+(isDe?'en':'de')+'/onboarding/'+named[1]+'/';
 if(/\/(?:en|de)\/(?:product|produkt)\/?/.test(path))return isDe?'/en/product/':'/de/produkt/';
 if(/\/(?:en|de)\/presentations/.test(path))return '/'+(isDe?'en':'de')+'/presentations/';
 if(/\/(?:en|de)\/videos/.test(path))return '/'+(isDe?'en':'de')+'/videos/';
 if(/\/(?:en|de)\/roi-calculator/.test(path))return '/'+(isDe?'en':'de')+'/roi-calculator/';
 if(/\/(?:en|de)\/roadmap/.test(path))return '/'+(isDe?'en':'de')+'/roadmap/';
 if(/\/(?:en|de)\/support/.test(path))return '/'+(isDe?'en':'de')+'/support/';
 if(/\/(?:en|de)\/onboarding/.test(path))return '/'+(isDe?'en':'de')+'/onboarding/';
 if(/\/(?:en\/customers|de\/erfolgsgeschichten)\/?$/.test(path))return isDe?'/en/customers/':'/de/erfolgsgeschichten/';
 if(/\/(?:en\/trust-center|de\/datenschutz)/.test(path))return isDe?'/en/trust-center/':'/de/datenschutz/';
 const story=path.match(/^\/(?:de\/erfolgsgeschichten|en\/stories)\/([^/]+)/);
 if(story)return isDe?'/en/stories/'+story[1]+'/':'/de/erfolgsgeschichten/'+story[1]+'/';
 return '/'+(isDe?'en':'de')+'/';
}
function markup(includeLocale){
 const path=location.pathname;
 const resources=[
  [isDe?'Präsentationen & Demos':'Presentations & Demos',presentations,'presentations'],
  ['Roadmap','/'+lang+'/roadmap/','roadmap'],
  [isDe?'ROI-Rechner':'ROI Calculator',roi,'roi-calculator']
 ];
 const help=[
  ['Onboarding','/'+lang+'/onboarding/','onboarding'],
  ['Support','/'+lang+'/support/','support'],
  ['Help Center','https://intercom.help/kickscale-gmbh/','external']
 ];
 const dropdown=(label,links,group)=>{
  const active=links.some(([text,href,segment])=>segment!=='external'&&path.includes('/'+segment+'/'));
  const items=links.map(([text,href,segment])=>{
   const external=segment==='external';
   const current=!external&&path.includes('/'+segment+'/');
   return '<a href="'+href+'"'+(current?' aria-current="page"':'')+(external?' target="_blank" rel="noopener noreferrer"':'')+'>'+text+(external?' ↗':'')+'</a>';
  }).join('');
  return '<details class="buyer-menu-group" data-buyer-menu data-buyer-group="'+group+'"><summary'+(active?' class="buyer-menu-active"':'')+'>'+label+'</summary><div class="buyer-menu-panel" role="group" aria-label="'+label+'">'+items+'</div></details>';
 };
 const locales=includeLocale?'<span class="buyer-locale"><a href="'+(isDe?opposite():location.pathname)+'"'+(!isDe?' aria-current="true"':'')+'>EN</a><a href="'+(isDe?location.pathname:opposite())+'"'+(isDe?' aria-current="true"':'')+'>DE</a></span>':'';
 return dropdown(isDe?'Produktinfos':'Product Info',resources,'product')
  +'<a href="/'+lang+'/videos/"'+(path.includes('/videos/')?' aria-current="page"':'')+'>Videos</a>'
  +dropdown(isDe?'Onboarding & Hilfe':'Onboarding & Support',help,'help')
  +'<a href="'+legal+'" target="_blank" rel="noopener noreferrer">'+(isDe?'Datenschutz':'Privacy')+' ↗</a>'+locales;
}
function renderBuyerNav(){
const nav=document.querySelector('header .topbar nav.nav') || document.querySelector('header nav#nav');
if(nav){
 const includeLocale=nav.classList.contains('nav') && !document.querySelector('header .locale');
 nav.classList.add('buyer-global-nav');
 nav.innerHTML=markup(includeLocale);
}
const menus=[...document.querySelectorAll('[data-buyer-menu]')];
for(const menu of menus)menu.addEventListener('toggle',()=>{if(menu.open)menus.forEach(o=>{if(o!==menu)o.open=false})});
for(const menu of menus){
 menu.addEventListener('pointerenter',()=>{if(matchMedia('(hover:hover) and (pointer:fine)').matches){menus.forEach(o=>{if(o!==menu)o.open=false});menu.open=true;}});
 menu.addEventListener('pointerleave',e=>{if(matchMedia('(hover:hover) and (pointer:fine)').matches && !menu.contains(e.relatedTarget))menu.open=false;});
 menu.addEventListener('focusout',e=>{if(!menu.contains(e.relatedTarget))menu.open=false});
}
document.addEventListener('keydown',e=>{if(e.key==='Escape')menus.forEach(m=>m.open=false)});
document.addEventListener('pointerdown',e=>{if(!e.target.closest('[data-buyer-menu]'))menus.forEach(m=>m.open=false)});
const search=document.querySelector('[data-buyer-search]');
if(search){
 const cards=[...document.querySelectorAll('[data-buyer-resource]')];
 const empty=document.querySelector('[data-buyer-empty]');
 const filter=()=>{
  const q=search.value.trim().toLocaleLowerCase();
  let shown=0;
  for(const card of cards){const hay=(card.dataset.keywords+' '+card.textContent).toLocaleLowerCase();const visible=hay.includes(q);card.hidden=!visible;if(visible)shown++}
  if(empty)empty.classList.toggle('visible',shown===0);
 };
 search.addEventListener('input',filter);
 document.addEventListener('keydown',e=>{if((e.ctrlKey||e.metaKey)&&e.key.toLowerCase()==='k'){e.preventDefault();search.focus();}});
 filter();
}
}
window.kickscaleRenderBuyerNav=renderBuyerNav;
renderBuyerNav();
})();