import * as THREE from 'three';
import { GLTFLoader } from 'three/addons/loaders/GLTFLoader.js';
import { OrbitControls } from 'three/addons/controls/OrbitControls.js';
const reduced=window.matchMedia?.('(prefers-reduced-motion: reduce)').matches ?? false;
function createRenderer(container,interactive=false){
 if(!window.WebGLRenderingContext)throw new Error('WebGL is unavailable');
 const renderer=new THREE.WebGLRenderer({alpha:true,antialias:window.innerWidth>700,powerPreference:'low-power'});
 renderer.setPixelRatio(Math.min(window.devicePixelRatio||1,window.innerWidth<620?1.1:1.35));renderer.setSize(container.clientWidth,container.clientHeight);renderer.outputColorSpace=THREE.SRGBColorSpace;
 renderer.domElement.setAttribute('aria-hidden','true');renderer.domElement.style.cssText='position:absolute;inset:0;width:100%;height:100%;pointer-events:'+(interactive?'auto':'none')+';z-index:1';
 container.appendChild(renderer.domElement);return renderer;
}
function addLights(scene){
 scene.add(new THREE.HemisphereLight(0xfff7ef,0x765c4b,2.1));
 const key=new THREE.PointLight(0xffdfc4,32,25);key.position.set(-3,4,6);scene.add(key);
 const rim=new THREE.PointLight(0xe6c9b1,18,18);rim.position.set(4,-2,4);scene.add(rim);
}
function makeLabelTexture(){
 const canvas=document.createElement('canvas');canvas.width=512;canvas.height=280;
 const ctx=canvas.getContext('2d');if(!ctx)return null;ctx.fillStyle='#f4e9de';ctx.fillRect(0,0,512,280);
 ctx.strokeStyle='#b18b65';ctx.lineWidth=3;ctx.strokeRect(18,18,476,244);
 ctx.textAlign='center';ctx.fillStyle='#5b463b';ctx.font='italic 34px Georgia';ctx.fillText('THE BEAUTY EDIT',256,100);
 ctx.fillStyle='#927564';ctx.font='500 23px Arial';ctx.fillText('SKINCARE',256,155);
 ctx.strokeStyle='#b18b65';ctx.lineWidth=2;ctx.beginPath();ctx.moveTo(150,180);ctx.lineTo(362,180);ctx.stroke();
 ctx.fillStyle='#8b7668';ctx.font='18px Arial';ctx.fillText('BOTANICAL SERUM  •  30 ML',256,218);
 const texture=new THREE.CanvasTexture(canvas);texture.colorSpace=THREE.SRGBColorSpace;return texture;
}
const labelTexture=makeLabelTexture();
function makeBottle(scene,{x=0,y=0,scale=1,tint=0xd6b7a8}={}){
 const group=new THREE.Group();group.position.set(x,y,0);group.scale.setScalar(scale);scene.add(group);
 const glass=new THREE.MeshPhysicalMaterial({color:tint,metalness:.12,roughness:.2,transparent:true,opacity:.94,clearcoat:1,clearcoatRoughness:.12});
 const gold=new THREE.MeshStandardMaterial({color:0xb18b65,metalness:.78,roughness:.23});
 const label=new THREE.MeshStandardMaterial({map:labelTexture||null,roughness:.8,color:labelTexture?0xffffff:0xf4e9de});
 const body=new THREE.Mesh(new THREE.CylinderGeometry(.62,.58,2.15,48,1,false),glass);body.position.y=-.1;group.add(body);
 const shoulder=new THREE.Mesh(new THREE.CylinderGeometry(.28,.58,.38,48),glass);shoulder.position.y=1.16;group.add(shoulder);
 const neck=new THREE.Mesh(new THREE.CylinderGeometry(.22,.22,.28,32),gold);neck.position.y=1.47;group.add(neck);
 const cap=new THREE.Mesh(new THREE.CylinderGeometry(.25,.25,.42,40),gold);cap.position.y=1.82;group.add(cap);
 const band=new THREE.Mesh(new THREE.CylinderGeometry(.625,.625,.055,48),gold);band.position.y=-.82;group.add(band);
 const plaque=new THREE.Mesh(new THREE.PlaneGeometry(.78,.42),label);plaque.position.set(0,-.12,.585);group.add(plaque);
 const line=new THREE.Mesh(new THREE.PlaneGeometry(.38,.018),gold);line.position.set(0,-.12,.592);group.add(line);
 return group;
}
function mountHero3D(container){
 let renderer,frame,observer,visibilityHandler;
 try{
  const scene=new THREE.Scene();const camera=new THREE.PerspectiveCamera(36,container.clientWidth/container.clientHeight,.1,100);camera.position.set(0,0,9);
  renderer=createRenderer(container);addLights(scene);if(container.classList.contains('taha-scene'))container.classList.add('is-three-dimensional');
  const orbitGroup=new THREE.Group();scene.add(orbitGroup);
  const orbit=new THREE.Mesh(new THREE.TorusGeometry(2.25,.012,8,180),new THREE.MeshBasicMaterial({color:0xb18b77,transparent:true,opacity:.55}));orbit.rotation.set(1.05,.18,-.35);orbitGroup.add(orbit);
  const orbit2=new THREE.Mesh(new THREE.TorusGeometry(1.65,.009,8,150),new THREE.MeshBasicMaterial({color:0xc9a98f,transparent:true,opacity:.42}));orbit2.rotation.set(.55,-.7,.5);orbitGroup.add(orbit2);
  const main=makeBottle(scene,{x:-.55,y:-.1,scale:.78,tint:0xc9a99a});const mini=makeBottle(scene,{x:1.25,y:-.65,scale:.52,tint:0xe0c9b9});
  const pearl=new THREE.Mesh(new THREE.SphereGeometry(.12,24,24),new THREE.MeshPhysicalMaterial({color:0xf2e5d8,metalness:.35,roughness:.12,clearcoat:1}));pearl.position.set(2,.95,.2);scene.add(pearl);
  const resize=()=>{const w=container.clientWidth,h=container.clientHeight;if(!w||!h)return;camera.aspect=w/h;camera.updateProjectionMatrix();renderer.setSize(w,h)};observer=new ResizeObserver(resize);observer.observe(container);
  const animate=()=>{if(document.hidden){frame=null;return;}frame=requestAnimationFrame(animate);const t=performance.now()*.001;main.position.y=-.1+Math.sin(t*.8)*.09;main.rotation.y=Math.sin(t*.35)*.12;mini.position.y=-.65+Math.sin(t*.8+1.2)*.12;mini.rotation.y=-.2+Math.sin(t*.4)*.15;orbitGroup.rotation.z+=.0015;pearl.position.y=.95+Math.sin(t*1.1)*.13;renderer.render(scene,camera)};const start=()=>{if(!frame&&!document.hidden)animate()};visibilityHandler=()=>{if(document.hidden){if(frame)cancelAnimationFrame(frame);frame=null}else start()};document.addEventListener('visibilitychange',visibilityHandler);if(reduced)renderer.render(scene,camera);else start();
 }catch(error){if(frame)cancelAnimationFrame(frame);if(observer)observer.disconnect();if(visibilityHandler)document.removeEventListener('visibilitychange',visibilityHandler);if(renderer)renderer.dispose();console.info('3D enhancement unavailable; CSS artwork remains visible.')}
}
function mountProductModel(container){
 let renderer,observer,frame,controls,visibilityHandler;
 try{
  const scene=new THREE.Scene();const camera=new THREE.PerspectiveCamera(35,container.clientWidth/container.clientHeight,.1,100);camera.position.set(0,0,5.5);
  renderer=createRenderer(container,true);addLights(scene);
  controls=new OrbitControls(camera,renderer.domElement);controls.enableDamping=true;controls.dampingFactor=.06;controls.enablePan=false;controls.minDistance=2.2;controls.maxDistance=10;controls.autoRotate=!reduced;controls.autoRotateSpeed=.7;controls.rotateSpeed=window.matchMedia?.('(pointer: coarse)').matches?0.65:1;controls.zoomSpeed=0.8;
  const render=()=>renderer.render(scene,camera);controls.addEventListener('change',render);
  const resize=()=>{const w=container.clientWidth,h=container.clientHeight;if(!w||!h)return;camera.aspect=w/h;camera.updateProjectionMatrix();renderer.setSize(w,h);render()};observer=new ResizeObserver(resize);observer.observe(container);
  container.dataset.modelState='loading';
  new GLTFLoader().load(container.dataset.modelUrl,(gltf)=>{
   container.dataset.modelState='loaded';
   const fallback=container.querySelector('.product-3d-fallback');if(fallback)fallback.hidden=true;const model=gltf.scene;const bounds=new THREE.Box3().setFromObject(model);const size=bounds.getSize(new THREE.Vector3());const center=bounds.getCenter(new THREE.Vector3());const factor=3.3/Math.max(size.x,size.y,size.z,1);
   model.scale.setScalar(factor);model.position.sub(center.multiplyScalar(factor));scene.add(model);render();
  },(progress)=>{if(progress.total>0)container.dataset.loadProgress=String(Math.round(progress.loaded/progress.total*100));},()=>{container.dataset.modelState='fallback';if(frame)cancelAnimationFrame(frame);if(observer)observer.disconnect();if(visibilityHandler)document.removeEventListener('visibilitychange',visibilityHandler);if(controls)controls.dispose();if(renderer){renderer.dispose();renderer.domElement.remove()}const fallback=container.querySelector('.product-3d-fallback');if(fallback)fallback.hidden=false;container.setAttribute('aria-label','نمایش سه‌بعدی در دسترس نیست؛ تصویر جایگزین محصول نمایش داده شده است.')});
  const animate=()=>{if(document.hidden){frame=null;return;}frame=requestAnimationFrame(animate);controls.update();render()};const start=()=>{if(!reduced&&!frame&&!document.hidden)animate()};visibilityHandler=()=>{if(document.hidden){if(frame)cancelAnimationFrame(frame);frame=null}else start()};document.addEventListener('visibilitychange',visibilityHandler);if(!reduced)start();else render();
 }catch(error){if(frame)cancelAnimationFrame(frame);if(observer)observer.disconnect();if(visibilityHandler)document.removeEventListener('visibilitychange',visibilityHandler);if(controls)controls.dispose();if(renderer){renderer.dispose();renderer.domElement.remove()}const fallback=container.querySelector('.product-3d-fallback');if(fallback)fallback.hidden=false;container.setAttribute('aria-label','نمایش سه‌بعدی در دسترس نیست؛ تصویر جایگزین محصول نمایش داده شده است.')}
}
const hero = document.querySelector('.hero-art');
if (hero && !reduced) mountHero3D(hero);
const productViewer=document.querySelector('.product-3d-viewer');if(productViewer)mountProductModel(productViewer);
const productStage=document.querySelector('[data-3d-placeholder="true"]');if(productStage&&!productViewer&&!reduced)mountHero3D(productStage);

if(window.gsap&&!reduced){
 const heroCopy=document.querySelector('.hero-copy');
 if(heroCopy&&heroCopy.children.length){
  window.gsap.from([...heroCopy.children],{y:22,opacity:0,duration:.8,stagger:.12,ease:'power2.out'});
 }
 window.gsap.utils.toArray('.category-card,.product-card').forEach(card=>{
  card.addEventListener('mouseenter',()=>window.gsap.to(card,{y:-5,duration:.25}));
  card.addEventListener('mouseleave',()=>window.gsap.to(card,{y:0,duration:.25}));
 });
}

/* Shared product-card add-to-cart dialog */
(() => {
    const modal = document.getElementById('taha-cart-modal');
    if (!modal) return;

    const panel = modal.querySelector('.taha-cart-modal-panel');
    const title = document.getElementById('taha-cart-modal-title');
    const description = document.getElementById('taha-cart-modal-description');
    const variantField = document.getElementById('taha-cart-variant-field');
    const variantSelect = document.getElementById('taha-cart-variant');
    const quantityInput = document.getElementById('taha-cart-quantity');
    const stockNote = document.getElementById('taha-cart-stock-note');
    const modalFeedback = document.getElementById('taha-cart-modal-feedback');
    const confirmButton = document.getElementById('taha-cart-confirm');
    let activeButton = null;
    let activeCard = null;
    let variants = [];
    let selectedVariant = null;
    let lastFocusedElement = null;

    const checkIcon = '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="m5 12 4.2 4.2L19 6.8"/></svg>';
    const cartIcon = '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M3 3h2l2.2 11.2a2 2 0 0 0 2 1.6h8.9a2 2 0 0 0 1.9-1.4L22 8H6"/><circle cx="10" cy="20" r="1.3"/><circle cx="18" cy="20" r="1.3"/></svg>';

    function setCardFeedback(type, message) {
        if (!activeCard) return;
        const feedback = activeCard.querySelector('[data-cart-feedback]');
        if (!feedback) return;
        feedback.hidden = false;
        feedback.className = 'product-card-feedback ' + (type === 'success' ? 'is-success' : 'is-error');
        feedback.textContent = message;
    }

    function updateQuantityLimit() {
        const stock = selectedVariant
            ? Number(selectedVariant.stock || 0)
            : Number(activeButton?.dataset.cartStock || 0);
        const max = Math.min(20, stock);
        quantityInput.max = String(Math.max(1, max));
        if (Number(quantityInput.value) > max && max > 0) quantityInput.value = String(max);
        stockNote.textContent = stock > 0
            ? 'موجودی ثبت‌شده: ' + stock.toLocaleString('fa-IR') + ' عدد'
            : 'این محصول یا تنوع در حال حاضر موجود نیست.';
        confirmButton.disabled = max < 1 || (variants.length > 0 && (!selectedVariant || selectedVariant.price === null));
    }

    function openDialog(button) {
        activeButton = button;
        activeCard = button.closest('[data-product-card]');
        variants = [];
        selectedVariant = null;
        lastFocusedElement = button;

        try {
            variants = JSON.parse(button.dataset.cartVariants || '[]');
        } catch (error) {
            variants = [];
        }

        title.textContent = 'افزودن به سبد خرید';
        description.textContent = button.dataset.cartName || 'محصول انتخاب‌شده';
        modalFeedback.hidden = true;
        modalFeedback.textContent = '';
        quantityInput.value = '1';
        variantSelect.replaceChildren();

        if (variants.length) {
            variantField.hidden = false;
            const placeholder = document.createElement('option');
            placeholder.value = '';
            placeholder.textContent = 'ابتدا تنوع محصول را انتخاب کن';
            variantSelect.append(placeholder);

            variants.forEach(variant => {
                const option = document.createElement('option');
                option.value = String(variant.id);
                option.textContent = variant.name + (variant.price === null ? ' · استعلام قیمت' : '');
                option.disabled = Number(variant.stock || 0) < 1 || variant.price === null;
                variantSelect.append(option);
            });
            stockNote.textContent = 'برای ادامه، نوع یا حجم محصول را انتخاب کن.';
            confirmButton.disabled = true;
        } else {
            variantField.hidden = true;
            updateQuantityLimit();
        }

        modal.hidden = false;
        document.body.classList.add('taha-cart-modal-open');
        if (variants.length) variantSelect.focus();
        else quantityInput.focus();
    }

    function closeDialog() {
        modal.hidden = true;
        document.body.classList.remove('taha-cart-modal-open');
        if (lastFocusedElement?.isConnected) lastFocusedElement.focus();
        activeButton = null;
        activeCard = null;
    }

    document.addEventListener('click', event => {
        const openButton = event.target.closest('[data-cart-open]');
        if (openButton && !openButton.disabled) {
            event.preventDefault();
            openDialog(openButton);
            return;
        }

        if (event.target.closest('[data-cart-close]')) {
            if (event.target.closest('.taha-cart-modal-panel') && !event.target.closest('.taha-cart-modal-close') && !event.target.closest('.taha-cart-modal-cancel')) return;
            closeDialog();
            return;
        }

        const quantityButton = event.target.closest('[data-cart-quantity]');
        if (quantityButton && !modal.hidden) {
            const delta = Number(quantityButton.dataset.cartQuantity || 0);
            const current = Number.parseInt(quantityInput.value, 10) || 1;
            const max = Number.parseInt(quantityInput.max, 10) || 20;
            quantityInput.value = String(Math.max(1, Math.min(max, current + delta)));
        }
    });

    variantSelect.addEventListener('change', () => {
        selectedVariant = variants.find(variant => String(variant.id) === variantSelect.value) || null;
        updateQuantityLimit();
    });

    quantityInput.addEventListener('input', () => {
        const max = Number.parseInt(quantityInput.max, 10) || 20;
        const value = Number.parseInt(quantityInput.value, 10);
        if (Number.isInteger(value) && value > max) quantityInput.value = String(max);
    });

    modal.addEventListener('click', event => {
        if (event.target === modal.querySelector('.taha-cart-modal-backdrop')) closeDialog();
    });

    document.addEventListener('keydown', event => {
        if (event.key === 'Escape' && !modal.hidden) closeDialog();
    });

    confirmButton.addEventListener('click', async () => {
        if (!activeButton || !activeCard) return;
        const quantity = Number.parseInt(quantityInput.value, 10);
        const max = Number.parseInt(quantityInput.max, 10) || 20;

        if (!Number.isInteger(quantity) || quantity < 1 || quantity > max) {
            const message = 'لطفاً تعداد معتبری در محدوده موجودی انتخاب کن.';
            modalFeedback.hidden = false;
            modalFeedback.className = 'taha-cart-modal-feedback is-error';
            modalFeedback.textContent = message;
            setCardFeedback('error', '✕ ' + message);
            return;
        }

        if (variants.length && !selectedVariant) {
            const message = 'لطفاً ابتدا نوع یا حجم محصول را انتخاب کن.';
            modalFeedback.hidden = false;
            modalFeedback.className = 'taha-cart-modal-feedback is-error';
            modalFeedback.textContent = message;
            setCardFeedback('error', '✕ ' + message);
            return;
        }

        const button = activeButton;
        const card = activeCard;
        const formData = new FormData();
        formData.append('_token', document.querySelector('meta[name="csrf-token"]')?.content || '');
        formData.append('quantity', String(quantity));
        formData.append('intent', 'add');
        if (selectedVariant) formData.append('variant_id', String(selectedVariant.id));

        confirmButton.disabled = true;
        confirmButton.textContent = 'در حال افزودن…';
        modalFeedback.hidden = true;
        button.disabled = true;

        try {
            const response = await fetch(button.dataset.cartUrl, {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: formData,
                credentials: 'same-origin'
            });
            let result = {};
            try { result = await response.json(); } catch (error) {}
            if (!response.ok) {
                const validationMessage = result.errors ? Object.values(result.errors).flat()[0] : null;
                throw new Error(result.message || validationMessage || 'افزودن محصول به سبد خرید انجام نشد.');
            }

            const successMessage = result.message || 'محصول با موفقیت به سبد خرید اضافه شد.';
            const variantName = selectedVariant ? ' (' + selectedVariant.name + ')' : '';
            setCardFeedback('success', '✓ ' + quantity.toLocaleString('fa-IR') + ' عدد از «' + (button.dataset.cartName || 'محصول') + variantName + '» با موفقیت به سبد خرید اضافه شد.');

            button.disabled = false;
            button.classList.add('is-added');
            button.innerHTML = checkIcon;
            button.setAttribute('aria-label', 'محصول با موفقیت به سبد خرید اضافه شد');
            button.title = 'با موفقیت اضافه شد';

            const cartCount = document.querySelector('.taha-cart span');
            if (cartCount && Number.isFinite(Number(result.cart_count))) {
                cartCount.textContent = Number(result.cart_count).toLocaleString('fa-IR');
            }
            modalFeedback.hidden = false;
            modalFeedback.className = 'taha-cart-modal-feedback is-success';
            modalFeedback.textContent = successMessage;
            closeDialog();
        } catch (error) {
            const message = error.message || 'ارتباط با فروشگاه برقرار نشد؛ دوباره تلاش کن.';
            setCardFeedback('error', '✕ ' + message);
            modalFeedback.hidden = false;
            modalFeedback.className = 'taha-cart-modal-feedback is-error';
            modalFeedback.textContent = message;
            button.disabled = false;
        } finally {
            confirmButton.textContent = 'تأیید و افزودن به سبد';
            if (!modal.hidden) updateQuantityLimit();
        }
    });
})();
