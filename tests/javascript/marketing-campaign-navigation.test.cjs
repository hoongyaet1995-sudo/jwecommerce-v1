const {test}=require('node:test');
const assert=require('node:assert/strict');
const {readFileSync}=require('node:fs');
const path=require('node:path');
let JSDOM;
try { ({JSDOM}=require('../../resources/admin/node_modules/jsdom')); } catch (error) {
 if (error.code!=='MODULE_NOT_FOUND') throw error;
 ({JSDOM}=require('jsdom'));
}
const script=readFileSync(path.join(__dirname,'../../public/marketing-studio/campaign-navigation.js'),'utf8');

async function withNavigation(pathname, inspect) {
 const dom=new JSDOM('<nav><ul id="navigation"><li><a class="sidebar-menu-link" data-studio-nav="campaigns" href="/admin/marketing/campaigns">Campaigns</a></li></ul></nav>',{url:'https://shop.example'+pathname,runScripts:'outside-only'});
 try {
  dom.window.eval(script);
  if(dom.window.document.readyState==='loading') {
   await new Promise(resolve=>dom.window.document.addEventListener('DOMContentLoaded',resolve,{once:true}));
  }
  inspect(dom.window.document.querySelector('[data-studio-nav=campaigns]'),dom.window.document.getElementById('campaign-nav-children'));
 } finally {dom.window.close();}
}

test('Post sits after Templates in the Campaigns menu and opens the existing Posts list',async()=>{
 await withNavigation('/admin/marketing/campaigns/templates',(campaigns,children)=>{
  const links=[...children.querySelectorAll(':scope > a')];
  assert.deepEqual(links.map(link=>link.textContent),['Campaigns','Templates','Post']);
  assert.equal(links[2].getAttribute('href'),'/admin/marketing/posts#posts');
  assert.equal(links[1].getAttribute('aria-current'),'page');
  assert.equal(campaigns.getAttribute('aria-expanded'),'true');
 });
});

test('Campaigns stays expanded and highlights Post for list, editor and detail fragments',async()=>{
 for(const hash of ['#posts','#editor/example','#post/example']) {
  await withNavigation('/admin/marketing/posts'+hash,(campaigns,children)=>{
   assert.equal(campaigns.getAttribute('aria-expanded'),'true');
   assert.equal(children.querySelector('[aria-current=page]').textContent,'Post');
   assert.equal(children.style.display,'grid');
  });
 }
});

test('Campaigns keeps its existing expand and collapse behavior off the posts page',async()=>{
 await withNavigation('/admin/marketing/automation',(campaigns,children)=>{
  assert.equal(campaigns.getAttribute('aria-expanded'),'false');
  campaigns.click();
  assert.equal(children.style.display,'grid');
  campaigns.click();
  assert.equal(children.style.display,'none');
 });
});