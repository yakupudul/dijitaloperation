<?php
/**
 * Çerez onayı ve Microsoft Clarity.
 * Clarity yalnız "Kabul ediyorum" diyen ziyaretçide yüklenir; tüm sayfa metni maskelenir.
 * Seçim tarayıcıda 180 gün saklanır; altbilgideki "Çerez tercihleri" ile değiştirilebilir.
 */
if (! defined('ABSPATH')) {
	exit;
}

function mxp_clarity_id(): string
{
	$id = (string) apply_filters('mxp_clarity_id', 'zu4t93qq49');
	return preg_match('/^[a-z0-9]{6,16}$/', $id) ? $id : '';
}

add_action('wp_footer', function () {
	if (is_user_logged_in() || is_admin()) {
		return;
	}
	$id = mxp_clarity_id();
	if ($id === '') {
		return;
	}
	$kvkk = home_url('/kvkk/');
	?>
<div class="cz" id="cz" role="dialog" aria-live="polite" aria-label="Çerez tercihi" hidden>
  <p>Sitemizi geliştirmek için ziyaretlerin nasıl gezildiğini Microsoft Clarity ile ölçüyoruz. Sayfadaki yazılar ve girdiğiniz bilgiler kaydedilmez. Ölçüm yalnız izin verirseniz çalışır. <a href="<?php echo esc_url($kvkk); ?>">KVKK aydınlatma metni</a></p>
  <div class="cz-b"><button type="button" class="cz-r" data-cz="hayir">Reddet</button><button type="button" class="cz-k" data-cz="evet">Kabul ediyorum</button></div>
</div>
<style>
.cz[hidden]{display:none}
.cz{position:fixed;left:calc(22px + env(safe-area-inset-left,0px));bottom:calc(22px + env(safe-area-inset-bottom,0px));z-index:70;max-width:440px;background:#fff;color:var(--text);border:1px solid var(--line);border-radius:var(--r);box-shadow:0 14px 40px rgba(10,28,58,.18);padding:20px 22px;font-size:15px;line-height:24px}
.cz a{color:var(--ink);text-decoration:underline;text-underline-offset:3px}
.cz-b{display:flex;gap:10px;margin-top:14px}
.cz-b button{flex:1;height:44px;border-radius:999px;font-weight:600;font-size:15px}
.cz-r{border:1px solid var(--line);color:var(--ink)}
.cz-r:hover{background:var(--grey)}
.cz-k{background:var(--navy);color:#fff}
.cz-k:hover{background:var(--navy-2)}
.f-bottom .cz-ac{font:inherit;color:inherit;text-decoration:underline;text-underline-offset:3px;padding:0}
@media (max-width:760px){.cz{left:12px;right:12px;max-width:none;bottom:calc(80px + env(safe-area-inset-bottom,0px));padding:16px 18px;font-size:14px;line-height:22px}}
</style>
<script>
(function(){
  var ID=<?php echo wp_json_encode($id); ?>,K='mxp_cerez',GUN=180,y=false;
  function oku(){try{var v=JSON.parse(localStorage.getItem(K)||'null');if(v&&v.t&&Date.now()-v.t<GUN*864e5)return v.s;}catch(e){}return null;}
  function yaz(s){try{localStorage.setItem(K,JSON.stringify({s:s,t:Date.now()}));}catch(e){}}
  function yukle(){
    if(y)return;y=true;
    document.body.setAttribute('data-clarity-mask','True');
    (function(c,l,a,r,i,t,s){c[a]=c[a]||function(){(c[a].q=c[a].q||[]).push(arguments)};t=l.createElement(r);t.async=1;t.src='https://www.clarity.ms/tag/'+i;s=l.getElementsByTagName(r)[0];s.parentNode.insertBefore(t,s);})(window,document,'clarity','script',ID);
    window.clarity('consentv2',{ad_Storage:'denied',analytics_Storage:'granted'});
  }
  function sil(){
    if(window.clarity){try{window.clarity('consentv2',{ad_Storage:'denied',analytics_Storage:'denied'});}catch(e){}}
    ['_clck','_clsk','CLID','MUID'].forEach(function(n){document.cookie=n+'=; Max-Age=0; path=/';document.cookie=n+'=; Max-Age=0; path=/; domain=.'+location.hostname.replace(/^www\./,'');});
  }
  var b=document.getElementById('cz');if(!b)return;
  function ac(){b.hidden=false;}
  b.addEventListener('click',function(e){var t=e.target.closest('[data-cz]');if(!t)return;var s=t.getAttribute('data-cz');var once=oku();yaz(s);b.hidden=true;if(s==='evet'){yukle();}else{sil();if(once==='evet'&&y)location.reload();}});
  document.addEventListener('click',function(e){if(e.target.closest('[data-cerez]')){e.preventDefault();ac();}});
  var s=oku();if(s==='evet')yukle();else if(s===null)ac();
})();
</script>
	<?php
}, 30);
