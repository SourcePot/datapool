jQuery(document).ready(function(){

/** BASIC PAGE CONTENT STYLING **/
	if (jQuery('article.transparent').length){
		jQuery('div.bg-media').hide();
		jQuery('article').fadeIn(300,function(){
			var posHeight={'pos':jQuery('article.transparent').position(),'height':jQuery('article.transparent').outerHeight()};
			jQuery('div.bg-media').css({'height':(posHeight['pos']['top']+posHeight['height'])}).fadeIn(300);
		});
	} else {
		jQuery('article').fadeIn(300);
	}
	jQuery('div.second-menu').css({'height':0,'overflow':'hidden'});
	jQuery('a.first-menu').on('click',function(element){
        element.preventDefault();
		if (jQuery('div.second-menu').css('height').length>3){
			collapseMenu(true);
		} else {
			jQuery('div.second-menu').css({'height':'auto'});
		}
	});
	jQuery('select.menu,ul.menu').on('click',function(element){
		collapseMenu(false);
	});
	function collapseMenu(animate){
		if (animate){
			jQuery('div.second-menu').css({'height':'auto'}).animate({'height':0},200);
		} else {
			jQuery('div.second-menu').css({'height':0});
		}
	}
	addSafetyCoverEvent();
	function addSafetyCoverEvent(){
		jQuery('p.cover').off('click').on('click',safetyCoverClick);
	}
	function safetyCoverClick(element){
		let height=jQuery(this).parent('.cover-wrapper').height()+'px';
		jQuery(this).animate({'top':height},500).delay(5000).animate({'top':0},200);
	}

    // Elements with a "trigger-id" click the button with that id: text and password fields on Enter, other elements on change.
    // Called on page load and after every container reload, each element is set up only once.
    initTriggerIds();
    function initTriggerIds(){
        jQuery('[trigger-id]').not('[trigger-init]').each(function(i){
            let btnSelector='#'+jQuery(this).attr('trigger-id');
            jQuery(this).attr('trigger-init','1');
			if (jQuery(this).attr("type")==='text' || jQuery(this).attr("type")==='password'){
                jQuery(this).off('keydown').on('keydown',function(e){
                    if (e.keyCode===13){
                        e.preventDefault();
                        jQuery(btnSelector).click();
                    }
                });
            } else if (jQuery(this).is('.file-upload[type=file]')){
                // upload fields are handled by fileupload.js, which sends the files one by one
                jQuery(btnSelector).hide();
            } else {
                jQuery(this).off('change').on('change',function(e){
                    jQuery(btnSelector).click();
                });
                jQuery(btnSelector).hide();
            }
        });
    }

/** Geo location **/
	const options = {
		maximumAge: 300000,
		timeout: 15000,
		enableHighAccuracy: true // more accurate, but might take longer
	};

	function success(pos) {
		const crd = pos.coords;
		jQuery.ajax({
			method:"POST",
			url:'js.php',
			data:{'function':'updateUserLocationHook','Geo':{'lat':crd.latitude,'lon':crd.longitude,'alt':crd.altitude,'accuracy':crd.accuracy}},
			dataType: "json"
		});
	}

	function error(err) {
		// report the error once per browser session only, e.g. if the user has blocked location access
		if (sessionStorage.getItem('userLocationErrorSent')){return;}
		sessionStorage.setItem('userLocationErrorSent','1');
		jQuery.ajax({
			method:"POST",
			url:'js.php',
			data:{'function':'updateUserLocationHook','Geo':{'error':err.code,'message':err.message}},
			dataType: "json"
		});
	}

	if (jQuery('#user-location-hook').length>0){
		navigator.geolocation.getCurrentPosition(success, error, options);
	}

/** STEP-BY-STEP ENTRY PRESENTATION (loadEntry), used e.g. by the forum **/
	var busyLoadingEntry=false,mediaElements=[],lastMediaId='',mediaWasTriggered=false;
	function loadNextEntry(){
		let obj=jQuery('[function=loadEntry]:visible').first();
		if (busyLoadingEntry===false){
			let arr={
				'selector':{'Source':jQuery(obj).attr('source'),'EntryId':jQuery(obj).attr('entry-id')},
				'settings':{'presentEntry':jQuery(obj).attr('class')},
				'style':jQuery(obj).attr('style'),'class':jQuery(obj).attr('class'),
				'function':jQuery(obj).attr('function'),
				'replaceSelector':'[function=loadEntry][entry-id='+jQuery(obj).attr('entry-id')+']'
			};
			if (arr['selector']['EntryId']==undefined){
				if (!mediaWasTriggered){
					playMedia(lastMediaId);
					mediaWasTriggered=true;
				}
			} else {
				loadNextSelectedView(arr);
			}
		}
	}
	const loadNextSelectedView=function(arr){
		busyLoadingEntry=true;
		jQuery.ajax({
			method:"POST",
			url:'js.php',
			data:arr,
			dataType: "json"
		}).done(function(data){
            if ('htmlSelector' in arr){
				jQuery(arr['htmlSelector']).html(data['arr']);
			} else {
				jQuery(arr['replaceSelector']).replaceWith(data['arr']);
			}
			jQuery('[id=js-refresh]').click();
			let media=jQuery(data['arr']).find('video,audio');
			if (media.length>0){
				let mediaId=media.attr('id');
				jQuery('#'+mediaId).get(0).pause();
				addEvent2media(mediaId);
			}
		}).fail(function(data){
			console.log(data);
		}).always(function(){
			busyLoadingEntry=false;
		});
	}

	function playMedia(mediaId){
		for(const mediaElement of mediaElements){
			if (mediaElement==mediaId){
				document.getElementById(mediaElement).play();
			} else {
				document.getElementById(mediaElement).pause();
			}
		}
	}

	function addEvent2media(mediaId){
		lastMediaId=mediaId;
		mediaElements.push(mediaId);
		jQuery('#'+mediaId).on('play',function(event){
			playMedia(jQuery(this).attr('id'));
		});
	}

/** Image shuffle **/
	function nextMediaShuffleItem(){
		jQuery('div[class=mediashuffle]').each(function(shuffleIndex){
			var lastElemetWasVisible=false,noneUpdated=true,shuffle=jQuery(this);
			jQuery(shuffle).children('article').each(function(entryIndex){
				if (lastElemetWasVisible){
					jQuery(this).css('z-index',10);
					lastElemetWasVisible=false;
					noneUpdated=false;
				} else {
					lastElemetWasVisible=(parseInt(jQuery(this).css('z-index'))>5);
					jQuery(this).css('z-index',5);
				}
			});
			if (noneUpdated){
				jQuery(shuffle).children('article').eq(0).css('z-index',10);
			}
		});
	}

/** GeoTools dynamic map **/
    var mapEntryObjArr=[];
    var mapEntries={};
    loadDynamicMap();

    function loadDynamicMap(){
        mapEntries={};
        mapEntryObjArr=[];
		if (jQuery('[function=getDynamicMap]').length===0){
			entries2dynamicMap();
			return;
		}
		loadMapGeoArr();
		// one request per entry: elements of the same entry (e.g. its buttons) share Source and EntryId
		let seen={};
		jQuery('[entry-id][source]').each(function(){
			let key=jQuery(this).attr('source')+'|'+jQuery(this).attr('entry-id');
			if (seen[key]){return true;}
			seen[key]=true;
			mapEntryObjArr.push(this);
		});
		loadMapEntry();
	}

	function loadMapGeoArr(){
		jQuery('[data-lat][data-lon]').each(function(i){
			let lat=parseFloat(jQuery(this).attr('data-lat')),lon=parseFloat(jQuery(this).attr('data-lon'));
			if (isNaN(lat) || isNaN(lon)){return true;}
			mapEntries[i]={'EntryId':i,'Name':jQuery(this).attr('data-datetime'),'Folder':'Way point','Params':{'Geo':{'lat':lat,'lon':lon}}};
		});
	}

    function loadMapEntry(){
        let obj=mapEntryObjArr.shift();
		if (obj===undefined){
			entries2dynamicMap();
			return;
		}
        let arr={'Source':jQuery(obj).attr('source'),'EntryId':jQuery(obj).attr('entry-id'),'function':'entryById'};
        jQuery.ajax({
            method:"POST",
            url:'js.php',
            data:arr,
            dataType:"json"
        }).done(function(data){
            if (data && data['arr'] && data['arr']['EntryId']!==undefined){
                mapEntries[data['arr']['EntryId']]=data['arr'];
            }
        }).fail(function(data){
            console.log(data);
        }).always(function(){
			loadMapEntry();
        });
    }
    function entries2dynamicMap(){
		if (jQuery('[data-location]').length==0){return true;}
		let location=jQuery('[data-location]').attr('data-location').split(',');
        let map=L.map('dynamic-map');
        map.setView([location[0],location[1]],location[2]);
        L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png',{
				maxZoom: 19,
				attribution: '&copy; <a href="http://www.openstreetmap.org/copyright">OpenStreetMap</a>'
			}).addTo(map);
        var selectBtns={};
        for (const [key,value] of Object.entries(mapEntries)){
            if (value['Params'] && typeof value['Params']['Geo']!=='undefined'){
				let lat=parseFloat(value['Params']['Geo']['lat']);
				let lon=parseFloat(value['Params']['Geo']['lon']);
				if (isNaN(lat) || isNaN(lon)){continue;}
				let marker=L.marker([lat,lon]).addTo(map);
                L.tooltip().setLatLng([lat,lon]).setContent(value['Folder']+'<br/>'+value['Name']).addTo(map);
                selectBtns[jQuery(marker).attr('_leaflet_id')]=value['EntryId'];
				marker.on('click',function(e){
                    var selectBtnEntryId=selectBtns[jQuery(this).attr('_leaflet_id')];
					for (const buttonObj of jQuery('button[entry-id="'+selectBtnEntryId+'"]')){
						if (buttonObj.innerHTML === "✦"){
							jQuery(buttonObj).click();
						}
					}
                });
            }
        }
    }

/** PRINTING **/
    jQuery('button:contains("❐")').on('click',function(e){
        e.preventDefault();
        window.print();
    });

/** EMOJI PROCESSING **/
	addEmojiEvent();
	function addEmojiEvent(){
		jQuery('a.emoji').off('click').on('click',emojiClick);
	}
	function emojiClick(element){
		element.preventDefault();
		element.stopPropagation();
		let selector='#'+jQuery(this).attr('target');
		let text=jQuery(selector).val()+jQuery(this).html().replace(/<\/?[^>]+(>|$)/g,"");
		jQuery(selector).val(text);
	}

/** IMAGE VIEWER **/
	let imgs=[];
	loadImageData();
	function loadImageData(){
		imgs=[];
		jQuery('div[class*=preview]').each(function(imgIndex){
			let img={'id':jQuery(this).attr('id'),'Source':jQuery(this).attr('source'),'EntryId':jQuery(this).attr('entry-id'),'index':imgs.length};
			imgs.push(img);
			jQuery(this).off('click').on('click',loadImageByItem);
		});
    }

    function loadImageByItem(){
		var itemId=jQuery(this).attr('id');
        jQuery(imgs).each(function(index){
			if (imgs[index]['id']!=undefined){
				if (imgs[index]['id'].localeCompare(itemId)===0){
					loadImage(index);
					return false;
				}
			}
        });
    }

	function loadImage(index){
        let data={'function':'loadImage','selector':imgs[index]};
        jQuery.ajax({
			method:"POST",
			url:'js.php',
			data:data,
			dataType: "json"
		}).done(function(data){
			addImageToOverlay(data['arr'],index);
		}).fail(function(data){
			console.log(data);
		});
	}
	function addImageToOverlay(img,index){
        let lastIndex=imgs.length-1,page=index+1,lastPage=lastIndex+1;
		let html='';
		let imgBtn='<a style="float:inherit;" id="prev-img-btn">&#10096;&#10096;</a><a style="float:inherit;" id="next-img-btn">&#10097;&#10097;</a>';
		html=html+'<p style="float:inherit;" id="img-index">'+page+' of '+lastPage+'</p>';
		html=html+'<img style="float:inherit;" id="overlay-image" src="'+img['src']+'" class="'+img['class']+'" title="'+img['title']+'" index="'+index+'"></img>';
		html=html+'<p style="float:inherit;" id="overlay-title">'+img['title']+'</p>';
		html=html+imgBtn;
		let htmlObj=$(html);
		jQuery('#overlay').fadeIn(500,function(){
			jQuery('#overlay-image-container').html(htmlObj).fadeIn(400);
			jQuery('#overlay,#overlay-image').off('click.overlay').on('click.overlay',closeImageOverlay);
			jQuery('#prev-img-btn').on('click',function(e){
				e.stopPropagation();
				if (index==0){index=lastIndex;} else {index--;}
				loadImage(index);
			});
			jQuery('#next-img-btn').on('click',function(e){
				e.stopPropagation();
				if (index>=lastIndex){index=0;} else {index++;}
				loadImage(index);
			});
		});
	}
	function closeImageOverlay(){
		jQuery('#overlay').hide();
		jQuery('#overlay-image-container').hide();
	}
	// keyboard: arrow keys browse the images, Escape closes the overlay
	document.addEventListener("keydown",function(e){
		if (e.key=="Escape"){
			if (jQuery('#overlay').is(":visible")){
				closeImageOverlay();
			}
		} else if (e.key=="ArrowLeft"){
			if (jQuery('#overlay').is(":visible")){
				jQuery('#prev-img-btn').click();
			}
		} else if (e.key=="ArrowRight"){
			if (jQuery('#overlay').is(":visible")){
				jQuery('#next-img-btn').click();
			}
		}
	});

/** CANVAS INTERACTIVITY **/
	initDraggable();
	function initDraggable(){
		let editoBtn=jQuery('.canvas-cntr-btn').html();
		if (editoBtn!="✖"){
			return false;
		}
		jQuery("div[class^='canvas-']").each(function(containerIndex){
			if (typeof jQuery(this).attr('entry-id')!=='undefined'){
				jQuery(this).draggable({
					containment:'parent',
					grid:[5,5],
					stop: function(){
						let top=5*Math.round(parseInt(jQuery(this).css('top'))/5);
						let left=5*Math.round(parseInt(jQuery(this).css('left'))/5);
						let arr={
							'Content':{'Style':{'top':top,'left':left}},
							'Source':jQuery(this).attr('source'),
							'EntryId':jQuery(this).attr('entry-id'),
							'function':'setCanvasElementStyle',
						};
						jQuery.ajax({
                            method:"POST",
                            url:'js.php',
                            data:arr,
                            dataType:"json"
                        }).fail(function(data){
                            console.log(data);
                        });
					}
				});
			}
		});
	}

	let isBusyUDS=[],originalCss=[];
	function updateDynamicStyle(){
		jQuery("[dynamic-style-id]").each(function(canvasElementIndex){
			let data={'function':'getDynamicStyle','dynamic-style-id':jQuery(this).attr("dynamic-style-id")};
			let canvasElement=jQuery(this),dynamicStyleId=data['dynamic-style-id'];
			if (typeof originalCss[dynamicStyleId]=='undefined'){
				originalCss[dynamicStyleId]=jQuery(canvasElement).attr('style');
			}
			if (isBusyUDS[dynamicStyleId]==true){
				// skip this element only, the others are still updated
				return true;
			}
			isBusyUDS[dynamicStyleId]=true;
			jQuery.ajax({
				method:"POST",
				url:'js.php',
				data:data,
				dataType: "json"
			}).done(function(data){
				if (Object.hasOwn(data['arr'],"property")===false || Object.hasOwn(data['arr'],"value")===false){
					jQuery('[dynamic-style-id='+dynamicStyleId+']').attr('style',originalCss[dynamicStyleId]);
				} else {
					jQuery(canvasElement).css(data['arr']['property'],data['arr']['value']);
				}
			}).fail(function(data){
				console.log(data);
			}).always(function(data){
				isBusyUDS[dynamicStyleId]=false;
			});
		});

	}

/** USER ACTIONS on DataExplorer canvas elements **/
	showUserActions();
	function showUserActions(){
		// only pages with canvas elements show user actions
		if (jQuery("[class^='canvas-'][entry-id]").length===0){return;}
		jQuery.ajax({
			method:"POST",
			url:'js.php',
		    data:{'function':'getUserActions'},
            dataType:"json"
        }).done(function(data){
			jQuery('.user-action').remove();
			for(const [key,arr] of Object.entries(data['arr'])){
				// the user name is inserted as text, never as html
				let userAction=jQuery('<div class="user-action"></div>').attr('style','border:2px solid '+arr['color']+';').text(arr['User']);
				jQuery('[entry-id="'+arr['canvas-element']+'"]').append(userAction);
			};
        }).fail(function(data){
			jQuery('.user-action').remove();
			console.log(data);
		});
	}

/** SYMBOL LOGIN FORM **/
	addSymbolLoginEvents();
	function addSymbolLoginEvents(){
		jQuery('[id*=_loginSymbol]').off('click').on('click',loginSymbolClick);
		jQuery('a.phrase-preview').off('click').on('click',clearPhrasePreview);
	}
	function loginSymbolClick(){
		let symbol=jQuery(this).html();
		let symbolId=jQuery(this).attr('id').split('_').shift();
		jQuery(this).remove();
		jQuery('div.phrase-preview').append(symbol);
		if (Math.random()>0.5){addScrambledSymbol();}
		addSymbol(symbolId);
		if (Math.random()>0.5){addScrambledSymbol();}
	}
	function clearPhrasePreview(){
		jQuery('div.phrase-preview').html('');
		jQuery('input.pass-phrase').val('');
	}
	function addSymbol(symbolId){
		let pass=jQuery('.pass-phrase').val();
		if (pass.length>0){pass=pass+'|'+symbolId;} else {pass=symbolId;}
		jQuery('.pass-phrase').val(pass);
	}
	function addScrambledSymbol(){
		let symbols=jQuery('.pass-phrase').val().split('|');
		if (symbols.length==0){return false;}
		let newSymbolId='',charArr=symbols[Math.floor(Math.random()*symbols.length)].split('');
		charArr.forEach(function(character,index){
			if (Math.random()>0.5){
				newSymbolId=newSymbolId+character;
			} else {
				newSymbolId=character+newSymbolId;
			}
		});
		if (charArr.join('').localeCompare(newSymbolId)==0){return false;}
		addSymbol(newSymbolId);
	}

/** OPTION FILTER **/
    addFilter();
    function addFilter(){
        jQuery('.filter').off('keyup.filter').on('keyup.filter',function(e){
            var selectId=jQuery(this).attr('id').split('-').pop(),filterText=jQuery(this).val().toUpperCase(),count=0;
            jQuery('#'+selectId).children('option').each(function(i){
                if (jQuery(this).html().toUpperCase().indexOf(filterText)===-1){
                    jQuery(this).hide();
                } else {
                    jQuery(this).show();
                    count++;
                }
            });
            jQuery('#count-'+selectId).html(count);
        });
    }

/** MISC-HELPERS **/
	let heartbeats=0;
	(function heartbeat(){
    	setTimeout(heartbeat,100);
		heartbeats++;
		if (heartbeats%3===0){
			loadNextEntry();
		}
		if (heartbeats%17===0){
			updateDynamicStyle();
		}
		if (heartbeats%10===0){
			nextMediaShuffleItem();
		}
		if (heartbeats%25===0){
			showUserActions();
		}
	})();
	markChanges();
	function markChanges(){
		jQuery('input[type=text],input[type=email],input[type=tel],input[type=password],textarea').off('keypress.markChanges').on('keypress.markChanges',function(e){
			jQuery(this).parent().parent().filter('tr').css({'background-color':'var(--attentionColorTransparent)'});
		});
		jQuery('select,input[type=date],input[type=datetime-local]').off('change.markChanges').on('change.markChanges',function(e){
			jQuery(this).parent().parent().filter('tr').css({'background-color':'var(--attentionColorTransparent)'});
		});
	}

	jQuery('[id=js-refresh]').on('click',function(event){
		event.preventDefault();
		addSafetyCoverEvent();
		initTriggerIds();
		addEmojiEvent();
		addSymbolLoginEvents();
		loadImageData();
		addFilter();
		markChanges();
	});

	animateBackground('swing');
	function animateBackground(easing){
		let width=Math.floor(100+Math.random()*40),height=Math.floor(100+Math.random()*40);
		let widthOffset=Math.floor(Math.random()*width),heightOffset=Math.floor(Math.random()*height);
		jQuery('div.bg-media[function=Home]').animate({
			'width':width+'%',
			'height':height+'%',
			'background-position-x':widthOffset+'%',
			'background-position-y':heightOffset+'%'
		},20000,easing,function(){
			animateBackground('linear');
		});
	}
	showBackgroundInfo();
	function showBackgroundInfo(){
		jQuery('p.bg-media').fadeIn(1000);
	}

});
