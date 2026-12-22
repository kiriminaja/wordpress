import { afterAll, expect, test } from 'bun:test';
import { mkdtempSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
import { resolve, join } from 'node:path';
import { compile, compileModule } from 'svelte/compiler';
import { happy } from './helpers/ui-runtime';
import { installNativeDialog, escapeNativeDialog } from './helpers/native-dialog';
const root=resolve(import.meta.dir,'..');
let buildDir: string | undefined;
let bundle: Promise<Buffer> | undefined;
afterAll(()=>{if(buildDir)rmSync(buildDir,{recursive:true,force:true});});
for(const staleStatus of ['unpaid','paid'])test(`retained dialog reopens for a different payment and ignores late ${staleStatus} response`,async()=>{
 const h=await fixture();try{
 await h.advance(6500);expect(h.requests).toHaveLength(1);const old=h.requests[0];expect(old.args[1]).toEqual({payment_id:'PAY-1',order_ids:'["KA-1","KA-2"]'});
 await h.close();expect(old.args[2].signal.aborted).toBe(true);await h.reopen('PAY-2',['KA-9','KA-10']);await h.advance(6500);expect(h.requests).toHaveLength(2);expect(h.requests[1].args[1]).toEqual({payment_id:'PAY-2',order_ids:'["KA-9","KA-10"]'});expect(h.requests[1].args[2].signal.aborted).toBe(false);
 old.resolve({status:200,data:{id:'PAY-1',status:staleStatus,amount:1,qr_content:'old-booking-qr'}});await h.settle();expect(h.target.querySelector('dialog[open]')).not.toBeNull();expect(h.target.querySelector('svg[data-qr]')).toBeNull();expect(h.target.textContent).not.toContain('PAY-1');expect(h.completed()).toBe(0);
 await h.reply({id:'PAY-2',status:'unpaid',amount:34000,qr_content:'new-booking-qr'});expect(h.target.querySelector('svg[data-qr]')?.getAttribute('data-qr')).toBe('new-booking-qr');expect(h.target.textContent).toContain('Code: PAY-2');expect(h.target.textContent).toContain('Rp34.000');expect(h.completed()).toBe(0);
 await h.advance(15000);expect(h.requests).toHaveLength(3);expect(h.requests[2].args[1]).toEqual({payment_id:'PAY-2',order_ids:'["KA-9","KA-10"]'});await h.reply({id:'PAY-2',status:'paid',amount:34000,qr_content:''});expect(h.target.querySelector('dialog[open]')).toBeNull();expect(h.completed()).toBe(1);await h.advance(30000);expect(h.requests).toHaveLength(3);
 }finally{await h.cleanup();}
});
test('changing payment identity while open aborts the previous lookup and resets its QR',async()=>{
 const h=await fixture();try{
 await h.advance(6500);await h.reply({id:'PAY-1',status:'unpaid',amount:12000,qr_content:'original-qr'});expect(h.target.querySelector('svg[data-qr]')).not.toBeNull();await h.advance(15000);expect(h.requests).toHaveLength(2);const old=h.requests[1];
 await h.identity('PAY-2',['KA-9']);expect(old.args[2].signal.aborted).toBe(true);expect(h.target.querySelector('svg[data-qr]')).toBeNull();await h.advance(6500);expect(h.requests).toHaveLength(3);expect(h.requests[2].args[1]).toEqual({payment_id:'PAY-2',order_ids:'["KA-9"]'});
 old.resolve({status:200,data:{id:'PAY-1',status:'paid',amount:12000,qr_content:'original-qr'}});await h.settle();expect(h.target.querySelector('dialog[open]')).not.toBeNull();expect(h.target.querySelector('svg[data-qr]')).toBeNull();expect(h.completed()).toBe(0);
 await h.reply({id:'PAY-2',status:'unpaid',amount:34000,qr_content:'replacement-qr'});expect(h.target.querySelector('svg[data-qr]')?.getAttribute('data-qr')).toBe('replacement-qr');expect(h.target.textContent).toContain('Code: PAY-2');expect(h.completed()).toBe(0);
 }finally{await h.cleanup();}
});
async function build(){
 const dir=buildDir=mkdtempSync(join(root,'node_modules','.instant-pay-build-'));
 const put=(name:string,source:string)=>writeFileSync(join(dir,name),source);
 put('ajax.ts',`export async function postWordPressAction(...args){return globalThis.__paymentRequest(...args);}`);
 put('qr.ts',`export function qr(node,options){node.setAttribute('data-qr',options.data);return {update(next){node.setAttribute('data-qr',next.data);},destroy(){}};}`);
 put('Production.svelte',readFileSync(join(root,'src/lib/payments/InstantScanToPayDialog.svelte'),'utf8').replace("'$lib/wordpress/ajax'","'./ajax.ts'").replace("'@svelte-put/qr/svg'","'./qr.ts'"));
 put('Host.svelte',`<script>import Production from './Production.svelte';let open=$state(true),paymentId=$state('PAY-1'),orderIds=$state(['KA-1','KA-2']);let completions=0;export function setOpen(next){open=next;}export function setPaymentId(next){paymentId=next;}export function setOrderIds(next){orderIds=next;}export function completed(){return completions;}</script><Production bind:open {paymentId} {orderIds} ajaxUrl="/ajax" nonce="nonce" i18n={{}} onComplete={()=>completions++} />`);
 put('entry.ts',`export {mount,unmount,flushSync} from 'svelte'; export {default as Host} from './Host.svelte';`);
 const result=await Bun.build({entrypoints:[join(dir,'entry.ts')],outdir:dir,naming:'runtime.js',target:'browser',conditions:['browser'],plugins:[{name:'svelte',setup(b){
 b.onResolve({filter:/^\$lib\/utils(?:\.js)?$/},()=>({path:join(root,'src/lib/utils.ts')}));
 b.onResolve({filter:/^\$lib\/components\/ui\//},({path})=>({path:join(root,'src/lib',path.slice(5).replace(/\/index\.js$/,''),'index.ts')}));
 b.onResolve({filter:/^\$lib\/transactions\//},({path})=>({path:join(root,'src/lib',path.slice(5)+'.ts')}));
 b.onResolve({filter:/^svelte$/},()=>({path:join(root,'node_modules/svelte/src/index-client.js')}));
 b.onLoad({filter:/\.svelte\.[jt]s$/},({path})=>({contents:compileModule(path.endsWith('.ts')?new Bun.Transpiler({loader:'ts'}).transformSync(readFileSync(path,'utf8')):readFileSync(path,'utf8'),{filename:path,generate:'client'}).js.code,loader:'js'}));
 b.onLoad({filter:/\.svelte$/},({path})=>({contents:compile(readFileSync(path,'utf8'),{filename:path,generate:'client'}).js.code,loader:'js'}));
 }}]});
 if(!result.success)throw new Error(result.logs.join('\n'));return readFileSync(join(dir,'runtime.js'));
}
async function fixture(){
 const win=new happy.Window({url:'https://fixture.test'});
 // Shim only canvas drawing, not the native Spinner component.
 win.HTMLCanvasElement.prototype.getContext = (() => Object.fromEntries(
  ['scale', 'clearRect', 'save', 'restore', 'beginPath', 'arc', 'fill', 'translate', 'rotate', 'moveTo', 'lineTo', 'closePath'].map(name => [name, () => {}]),
 )) as any;
 installNativeDialog(win);
 const saved=new Map<string,PropertyDescriptor|undefined>();
 const requests:any[]=[];const timers=new Map<number,{at:number,fn:()=>void}>();let now=1700000000000,counter=0;
 const globals={window:win,document:win.document,navigator:win.navigator,Node:win.Node,Element:win.Element,HTMLElement:win.HTMLElement,HTMLButtonElement:win.HTMLButtonElement,HTMLMediaElement:win.HTMLMediaElement,SVGElement:win.SVGElement,DocumentFragment:win.DocumentFragment,Text:win.Text,Comment:win.Comment,Event:win.Event,CustomEvent:win.CustomEvent,MutationObserver:win.MutationObserver,getComputedStyle:win.getComputedStyle.bind(win),requestAnimationFrame:win.requestAnimationFrame.bind(win),cancelAnimationFrame:win.cancelAnimationFrame.bind(win),setTimeout:(fn:()=>void,delay:number)=>{const id=++counter;timers.set(id,{at:now+(delay ?? 0),fn});return id;},clearTimeout:(id:number)=>timers.delete(id),__paymentRequest:(...args:any[])=>new Promise((resolve,reject)=>requests.push({args,resolve,reject}))};
 for(const [k,v] of Object.entries(globals)){saved.set(k,Object.getOwnPropertyDescriptor(globalThis,k));Object.defineProperty(globalThis,k,{configurable:true,writable:true,value:v});}
 const oldNow=Date.now;Date.now=()=>now;
 const dir=mkdtempSync(join(root,'node_modules','.instant-pay-runtime-'));writeFileSync(join(dir,'runtime.js'),await(bundle??=build()));
 const r=await import(join(dir,'runtime.js'));const target=win.document.createElement('main');win.document.body.append(target);const trigger=win.document.createElement('button');trigger.textContent='Open payment';win.document.body.prepend(trigger);trigger.focus();const host=r.mount(r.Host,{target});
 async function settle(){for(let i=0;i<20;i++){await Promise.resolve();r.flushSync();}}
 async function advance(ms:number){const end=now+ms;for(let i=0;i<100;i++){const next=[...timers].filter(([,v])=>v.at<=end).sort((a,b)=>a[1].at-b[1].at)[0];if(!next)break;now=next[1].at;timers.delete(next[0]);next[1].fn();await settle();}now=end;await settle();}
  async function identity(payment:string,ids:string[]){host.setPaymentId(payment);host.setOrderIds(ids);await settle();}
  await settle();return {target,trigger,requests,settle,advance,completed:()=>host.completed(),close:async()=>{host.setOpen(false);await settle();},reopen:async(payment:string,ids:string[])=>{host.setPaymentId(payment);host.setOrderIds(ids);host.setOpen(true);await settle();},identity,reply:async(data:any)=>{requests.at(-1).resolve({status:200,data});await settle();},cleanup:async()=>{await r.unmount(host);await settle();await advance(0);expect(timers.size).toBe(0);Date.now=oldNow;win.happyDOM.abort();for(const[k,d]of saved){if(d)Object.defineProperty(globalThis,k,d);else delete(globalThis as any)[k];}rmSync(dir,{recursive:true,force:true});}};
}
test('Instant Scan to Pay loads its own authenticated group, retains QR on refresh and closes on paid',async()=>{
 const h=await fixture();try{
 await h.advance(6500);expect(h.requests[0].args[0]).toBe('kiriof_instant_payment');expect(h.requests[0].args[1]).toEqual({payment_id:'PAY-1',order_ids:'["KA-1","KA-2"]'});expect(h.requests[0].args[2].nonce).toBe('nonce');
 await h.reply({id:'PAY-1',status:'unpaid',amount:12000,qr_content:'booking-qr'});expect(h.target.querySelector('svg[data-qr]')?.getAttribute('data-qr')).toBe('booking-qr');
 (h.target.querySelector('dialog[open] > footer button:last-child') as HTMLButtonElement).click();await h.settle();await h.advance(6500);await h.reply({id:'PAY-1',status:'unpaid',amount:null,qr_content:''});expect(h.target.textContent).toContain('Rp12.000');expect(h.target.querySelector('svg[data-qr]')).not.toBeNull();
 await h.advance(15000);expect(h.requests).toHaveLength(3);await h.reply({id:'PAY-1',status:'paid',amount:12000,qr_content:''});expect(h.target.querySelector('dialog[open]')).toBeNull();expect(h.requests).toHaveLength(3);
 }finally{await h.cleanup();}
});
test('close aborts pending Instant payment lookup and stale response cannot show QR',async()=>{
 const h=await fixture();try{await h.advance(6500);await h.close();expect(h.requests[0].args[2].signal.aborted).toBe(true);await h.reply({id:'PAY-1',status:'unpaid',amount:1,qr_content:'stale'});expect(h.target.querySelector('dialog[open]')).toBeNull();}finally{await h.cleanup();}
});
test('missing booking QR has safe unavailable state and mismatch is never shown',async()=>{
 const h=await fixture();try{await h.advance(6500);await h.reply({id:'WRONG',status:'unpaid',amount:1,qr_content:'wrong'});expect(h.target.querySelector('svg[data-qr]')).toBeNull();await h.advance(13000);(h.target.querySelector('dialog[open] > footer button:last-child') as HTMLButtonElement).click();await h.settle();await h.advance(6500);await h.reply({id:'PAY-1',status:'unpaid',amount:null,qr_content:''});expect(h.target.textContent).toContain('no longer available');expect(h.target.querySelector('svg[data-qr]')).toBeNull();}finally{await h.cleanup();}
});

test('payment lookup failure uses a real critical Banner', async () => {
 const h = await fixture(); try {
  for (let attempt = 0; attempt < 3; attempt++) {
   if (attempt > 0) {
    (h.target.querySelector('dialog[open] > footer button:last-child') as HTMLButtonElement).click();
    await h.settle();
   }
   await h.advance(6500);
   h.requests.at(-1).reject(new Error('Lookup unavailable'));
   await h.settle();
  }
  const critical = h.target.querySelector('.banner[data-tone="critical"][role="alert"]');
  expect(critical).not.toBeNull();
  expect(critical?.textContent).toContain('This payment QR is no longer available');
  expect(critical?.querySelector('[aria-hidden="true"] svg')).not.toBeNull();
  expect(h.target.querySelector('[data-slot="alert"]')).toBeNull();
 } finally { await h.cleanup(); }
});
test('missing payment QR uses a real warning Banner', async () => {
 const h = await fixture(); try {
  await h.advance(6500);
  await h.reply({ id: 'PAY-1', status: 'unpaid', amount: null, qr_content: '' });
  expect(h.target.querySelector('.banner[data-tone="critical"]')).toBeNull();
  const warning = h.target.querySelector('.banner[data-tone="warning"][role="status"]');
  expect(warning).not.toBeNull();
  expect(warning?.textContent).toContain('Refresh to check for a new QR.');
  expect(h.target.querySelector('svg[data-qr]')).toBeNull();
 } finally { await h.cleanup(); }
});

for (const dismissal of ['close button', 'escape']) test(`native Instant payment ${dismissal} aborts lookup and restores focus`, async () => {
 const h = await fixture(); try {
  await h.advance(6500);
  const dialog = h.target.querySelector('dialog[open]')!;
  expect(dialog.querySelector('h1')?.textContent).toBeTruthy();
  if (dismissal === 'escape') escapeNativeDialog(dialog);
  else (dialog.querySelector('header button') as HTMLButtonElement).click();
  await h.settle();
  expect(h.target.querySelector('dialog[open]')).toBeNull();
  expect(h.requests[0].args[2].signal.aborted).toBe(true);
  expect(h.trigger.ownerDocument.activeElement === h.trigger).toBe(true);
  await h.reply({ id: 'PAY-1', status: 'paid', amount: 12000, qr_content: '' });
  expect(h.completed()).toBe(0);
 } finally { await h.cleanup(); }
});
