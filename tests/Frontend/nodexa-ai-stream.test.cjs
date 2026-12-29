const assert = require('node:assert/strict');
const vm = require('node:vm');
const fs = require('node:fs');
class El {
  constructor(tag='div') { this.tag=tag; this.dataset={}; this.children=[]; this.listeners={}; this.isConnected=true; this.value=''; this.textContent=''; }
  append(...children) { for(const child of children){child.parentElement=this; this.children.push(child);} }
  replaceChildren(...children) {this.children=[];this.append(...children)}
  cloneNode(deep) { const result=new El(this.tag); result.className=this.className; if(deep)result.append(...this.children.map(c=>c.cloneNode(true)));return result;}
  get firstElementChild(){return this.children[0]}
  querySelector(sel){if(sel==='.nxai-welcome')return this.children.find(x=>x.className==='nxai-welcome');return null;}
  addEventListener(name,fn){this.listeners[name]=fn}
  remove(){if(this.parentElement)this.parentElement.children=this.parentElement.children.filter(x=>x!==this);this.isConnected=false;}
  focus(){}
}
const selectors=['[data-nxai-form]','[data-nxai-thread]','[data-nxai-input], #nxai-message','[data-nxai-server], #nxai-server','[data-nxai-consent]','[data-nxai-send]','[data-nxai-clear]','[data-nxai-status]'];
const els=Object.fromEntries(selectors.map(s=>[s,new El()]));
const [form,thread,input,server,consent,send,clear,status]=Object.values(els);
const welcome=new El();welcome.className='nxai-welcome';thread.append(welcome);
const root=new El();root.dataset={nxaiGlobal:'/global',endpoint:'/chat',nxaiConfirm:'/confirm'}; root.querySelector=s=>els[s]||null;
root.dataset.nxaiStreaming='1';
thread.scrollHeight=300;thread.clientHeight=300;thread.scrollTop=0;
const encoder=new TextEncoder();
const requests=[];
let fail=false;
const context={document:{querySelectorAll:()=>[root],querySelector:()=>({content:'csrf'}),createElement:tag=>new El(tag)},TextDecoder,URL,location:{href:'https://example.test',pathname:'/client/invoices/123'},console,
fetch:async(url,opt)=>{
 requests.push(JSON.parse(opt.body));let i=0;
 return {ok:true,headers:{get:()=> 'application/x-ndjson'},body:{getReader:()=>({
  read:async()=>{
   i++;
   if(i===1)return {value:encoder.encode('{"ready":true}\n{"delta":"Hej "}\n'),done:false};
   if(i===2){ assert.equal(thread.children.at(-1).children[1].textContent,'Hej ');assert.equal(status.textContent,'Nodexa AI skriver…');return {value:encoder.encode(fail?'{"error":"interrupted"}\n':'{"delta":"med dig"}\n{"done":true,"sources":[]}\n'),done:false}; }
   throw new Error('Should stop reading at terminal event');
  },cancel:async()=>{}
 })}};
}};
vm.runInNewContext(fs.readFileSync(require('node:path').join(__dirname, '../../public/js/nodexa-ai.js'),'utf8'),context);
(async()=>{
 consent.checked=true;input.value='Hej';
 await form.listeners.submit({preventDefault(){}});
 assert.equal(requests[0].stream,true);
 assert.equal(requests[0].module,'billing');
 assert.ok(!JSON.stringify(requests[0]).includes('/client/invoices/123'));
 assert.equal(thread.children.at(-1).children[1].textContent,'Hej med dig');
 assert.equal(input.value,'');
 fail=true;input.value='Igen';
 await form.listeners.submit({preventDefault(){}});
 assert.match(thread.children.at(-1).children[1].textContent,/Hej .*\n\[Svaret blev afbrudt/);
 assert.equal(input.value,'Igen');
 assert.equal(requests.length,2);
 assert.equal(requests[1].history.length,2);
 console.log('PASS: shows first delta before next read, finalizes, preserves interrupted answer and input');
})().catch(err=>{console.error(err);process.exit(1)});
