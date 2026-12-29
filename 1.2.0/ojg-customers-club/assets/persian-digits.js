/* Persian visual digits; normalize before AJAX/native form submission. */
(()=>{'use strict';const root=document.querySelector('.ojgcc');if(!root)return;
const fa='۰۱۲۳۴۵۶۷۸۹',toFa=s=>String(s).replace(/[0-9]/g,n=>fa[n]),toEn=s=>String(s).replace(/[۰-۹٠-٩]/g,n=>String('۰۱۲۳۴۵۶۷۸۹'.indexOf(n)>=0?'۰۱۲۳۴۵۶۷۸۹'.indexOf(n):'٠١٢٣٤٥٦٧٨٩'.indexOf(n)));
const skip='SCRIPT,STYLE,NOSCRIPT,TEXTAREA,INPUT,SELECT,OPTION,CODE,PRE';
function walk(node){if(node.nodeType===3){if(node.parentElement&&!node.parentElement.closest(skip)&&/[0-9]/.test(node.nodeValue))node.nodeValue=toFa(node.nodeValue);return;}if(node.nodeType!==1||node.matches(skip))return;const w=document.createTreeWalker(node,NodeFilter.SHOW_TEXT),a=[];while(w.nextNode())a.push(w.currentNode);a.forEach(walk);}
function decorate(el){if(el.dataset.ojgccDigits)return;if(el.matches('input[type="number"]')){el.type='text';el.inputMode='numeric';el.dataset.ojgccNumeric='1';}if(!el.matches('input[data-ojgcc-numeric]'))return;el.dataset.ojgccDigits='1';el.value=toFa(el.value);el.addEventListener('input',()=>{const a=el.selectionStart,b=el.selectionEnd;el.value=toFa(el.value);try{el.setSelectionRange(a,b)}catch(e){}});}
function scan(node){if(node.nodeType!==1)return;if(node.matches('input[type="number"],input[data-ojgcc-numeric]'))decorate(node);node.querySelectorAll?.('input[type="number"],input[data-ojgcc-numeric]').forEach(decorate);}
scan(root);walk(root);
new MutationObserver(rs=>rs.forEach(r=>{if(r.type==='characterData')walk(r.target);r.addedNodes.forEach(n=>{scan(n);walk(n)})})).observe(root,{subtree:true,childList:true,characterData:true});
// Capture before the existing AJAX submit handlers read FormData.
root.addEventListener('submit',e=>{const fields=[...e.target.querySelectorAll('input[data-ojgcc-numeric]')];fields.forEach(x=>x.value=toEn(x.value));setTimeout(()=>fields.forEach(x=>x.value=toFa(x.value)),0);},true);
})();
