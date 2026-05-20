(function(){
	function ready(fn){
		if(document.readyState==='loading'){
			document.addEventListener('DOMContentLoaded',fn);
		}else{
			fn();
		}
	}

	ready(function(){
		document.querySelectorAll('.wp-chatgpt-floating').forEach(function(root){
			var launcher=root.querySelector('[data-wp-chatgpt-launcher]');
			var close=root.querySelector('[data-wp-chatgpt-close]');
			var bubble=root.querySelector('[data-wp-chatgpt-bubble]');
			var bubbleClose=root.querySelector('[data-wp-chatgpt-bubble-close]');

			function openChat(){
				root.classList.add('is-open');
				root.setAttribute('aria-expanded','true');
			}

			function closeChat(){
				root.classList.remove('is-open');
				root.setAttribute('aria-expanded','false');
			}

			if(launcher){launcher.addEventListener('click',openChat);}
			if(close){close.addEventListener('click',closeChat);}
			if(bubble){
				bubble.addEventListener('click',function(event){
					if(event.target!==bubbleClose){openChat();}
				});
			}
			if(bubbleClose){
				bubbleClose.addEventListener('click',function(event){
					event.preventDefault();
					event.stopPropagation();
					if(bubble){bubble.remove();}
				});
			}
			document.addEventListener('keydown',function(event){
				if(event.key==='Escape'&&root.classList.contains('is-open')){closeChat();}
			});

			if(root.dataset.autoOpen==='1'){openChat();}
		});
	});
})();
