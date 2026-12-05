import {readFileSync} from 'node:fs';
import vm from 'node:vm';
import assert from 'node:assert/strict';
const listeners={}; let focused=false;
const field=(value='',checked=false)=>({value,checked,focus(){focused=true;},setAttribute(name,value){this[name]=value;}});
const makeRule=(enabled,id,status,audience)=>{
 const fields={'[data-field="enabled"]':field('',enabled),'[data-field="template"]':field(id),'[data-field="text"]':field(),'.tenoweb-os-rule-fields':{hidden:!enabled}};
 const section={hidden:true,open:false};
 const classes={toggle(){}};
 return {dataset:{status,audience},querySelector:s=>fields[s],querySelectorAll:()=>[],closest:()=>section,classList:classes,section};
};
const rules=[makeRule(true,'123','wc-processing','customer'),makeRule(false,'0','wc-processing','admin'),makeRule(false,'0','wc-pending','customer')];
const json=field(),message={textContent:''};
const form={
 querySelectorAll:s=>s==='.tenoweb-os-rule'?rules:[],
 querySelector:s=>({'[type="submit"]':{disabled:true},'.tenoweb-os-save-message':message,'#tenoweb-os-search':field(),'#tenoweb-os-active-only':field(),'.tenoweb-os-empty':{},'#tenoweb-os-count':{}}[s]),
 addEventListener:(name,callback)=>listeners[name]=callback
};
const context={document:{getElementById:id=>id==='tenoweb-os-settings'?form:json,querySelector:()=>null},window:{addEventListener(){}},URLSearchParams,Set,Number,TypeError};
vm.runInNewContext(readFileSync(new URL('../assets/admin.js',import.meta.url),'utf8'),context);
let prevented=false;
listeners.submit({preventDefault(){prevented=true;}});
assert.equal(prevented,false,'Inactive zero-valued templates must not prevent saving');
assert.equal(rules[1].querySelector('.tenoweb-os-rule-fields').hidden,true,'Inactive rule details stay collapsed');
let data=JSON.parse(json.value);
assert.equal(data['wc-processing'].customer.enabled,1);
assert.equal(data['wc-processing'].admin.enabled,0);
rules[0].querySelector('[data-field="template"]').value='0';
listeners.submit({preventDefault(){prevented=true;}});
assert.equal(prevented,true,'Active zero-valued template must fail validation');
assert.equal(focused,true);
assert.equal(rules[0].section.open,true);
assert.equal(rules[0].section.hidden,false);
console.log('Single active customer rule saves; invalid active rule is revealed and focused.');
