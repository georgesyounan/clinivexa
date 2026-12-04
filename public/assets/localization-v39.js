(() => {
  const D = JSON.parse(document.getElementById('clinivexa-i18n-data')?.textContent || '{}');
  const keys = Object.keys(D).sort((a,b) => b.length-a.length);
  const escape = s => s.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
  const pattern = keys.length ? new RegExp('(?<![\\p{L}\\p{N}_])(?:'+keys.map(escape).join('|')+')(?![\\p{L}\\p{N}_])','gu') : null;
  const folded = Object.fromEntries(Object.entries(D).map(([k,v])=>[k.toLowerCase(),v]));
  const translated = new Set(Object.values(D));
  const tr = text => { if (typeof text !== 'string' || !text.trim()) return text; const core = text.trim(); if (D[core] !== undefined) return text.replace(core,D[core]); if (translated.has(core)) return text; if(folded[core.toLowerCase()] !== undefined) return text.replace(core,folded[core.toLowerCase()]); return pattern ? text.replace(pattern,match => D[match] || match) : text; };
  window.cfT = tr;
  const memo = new WeakMap();
  const skip = node => !node.parentElement || !!node.parentElement.closest('script,style,textarea,code,pre,[data-i18n-skip]');
  function text(node) { if (skip(node) || memo.get(node) === node.nodeValue || translated.has(node.nodeValue.trim())) return; const value = tr(node.nodeValue); memo.set(node,value); if (node.nodeValue !== value) node.nodeValue=value; }
  function attributes(el) { if (el.closest('[data-i18n-skip]')) return; ['placeholder','title','aria-label','alt'].forEach(key => { if(el.hasAttribute(key)){const old=el.getAttribute(key);if(!translated.has(old.trim())){const value=tr(old);if(value!==old)el.setAttribute(key,value);}}}); }
  function scan(root) { if(root.nodeType===3){text(root);return;} if(root.nodeType!==1)return; attributes(root);const walk=document.createTreeWalker(root,NodeFilter.SHOW_TEXT);let node;while(node=walk.nextNode())text(node);root.querySelectorAll('[placeholder],[title],[aria-label],[alt]').forEach(attributes); }
  // Translate initial dynamic controls as well as later DOM updates. Patient values and document content marked data-i18n-skip are preserved.
  scan(document.body);
  new MutationObserver(changes => changes.forEach(change => { if(change.type==='characterData')text(change.target);else if(change.type==='attributes')attributes(change.target);else change.addedNodes.forEach(scan); })).observe(document.documentElement,{subtree:true,childList:true,characterData:true,attributes:true,attributeFilter:['placeholder','title','aria-label','alt']});
  const confirm=window.confirm.bind(window), alert=window.alert.bind(window);window.confirm=message=>confirm(tr(message));window.alert=message=>alert(tr(message));
})();
