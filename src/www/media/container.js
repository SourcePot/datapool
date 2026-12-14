jQuery(document).ready(function(){

    function formatTimeStamp(timestamp,timezone){
        const dtFormat=new Intl.DateTimeFormat('en-GB',{
            dateStyle:'short',
            timeStyle:'medium',
            timeZone: timezone
        });
        return dtFormat.format(new Date(timestamp*1000));
    }

    /** HTML-CONTAINER MANAGEMENT **/
    function containerBusy(containerId,isBusy){
        jQuery('div[busy-id=busy-'+containerId+']').toggle(isBusy===true);
    }

    /* Returns the ids of all containers on the page matching the selector, e.g. 'article[container-id][monitor-interval]' */
    function getContainerIds(selector='article[container-id]'){
        return jQuery(selector).map(function(){
            return jQuery(this).attr('container-id');
        }).get();
    }

    /** CONTAINER MONITOR: reloads containers whose data changed **/
    var monitorBusy=false;
    function containersMonitor(containerIds){
        if (monitorBusy || containerIds.length==0){return false;}
        monitorBusy=true;
        jQuery.ajax({method:"POST",
                    url:'js.php',
                    data:{'function':'containersMonitor','container-ids':containerIds},
                    dataType: "json"
                }).done(function(data){
                    let outdated=(data['arr']||{})['outdated']||[];
                    outdated.forEach(function(containerId){
                        reloadContainer(containerId);
                    });
                }).fail(function(data){
                    console.log(data);
                }).always(function(){
                    monitorBusy=false;
                });
        return true;
    }
    /* Checks one container after the other, all containers of the page in turn */
    var roundRobinIds=[];
    function monitorNextContainer(){
        if (monitorBusy){return false;}
        if (roundRobinIds.length==0){
            roundRobinIds=getContainerIds();
            if (roundRobinIds.length==0){return false;}
        }
        return containersMonitor([roundRobinIds.pop()]);
    }
    /* Containers with the attribute monitor-interval (seconds) are checked at that interval, e.g. the chat list */
    var monitorLastCheck={};
    function monitorFastContainers(){
        if (monitorBusy){return false;}
        let now=Date.now(),containerIds=[];
        jQuery('article[container-id][monitor-interval]').each(function(){
            let containerId=jQuery(this).attr('container-id');
            let interval=1000*Math.max(1,parseFloat(jQuery(this).attr('monitor-interval'))||0);
            if (now-(monitorLastCheck[containerId]||0)>=interval){
                monitorLastCheck[containerId]=now;
                containerIds.push(containerId);
            }
        });
        return containersMonitor(containerIds);
    }
    /* After a form was submitted in one container, other containers may show the changed data, e.g. a new chat message */
    function checkOtherContainers(exceptContainerId){
        containersMonitor(getContainerIds().filter(function(containerId){
            return containerId!==exceptContainerId;
        }));
    }

    /** CONTAINER EVENTS **/
    // [elements, event, Enter key only]: these events reload the container by clicking its reload button
    const RELOAD_TRIGGERS=[
        ['textarea,[type=text],[type=password],[type=email],[type=tel],[type=file]','focusout',false],
        ['[type=date],[type=datetime-local],[type=range],[type=checkbox],select','change',false],
        ['[type=date],[type=datetime-local],[type=text]','keypress',true],
    ];
    let attachedEvents={};
    attachMissingContainerEvents();
    function attachMissingContainerEvents(){
        getContainerIds().forEach(function(containerId){
            if (attachedEvents[containerId]===undefined){
                attachEventsToContainer(containerId);
                attachedEvents[containerId]=true;
            }
        });
    }
    function attachEventsToContainer(containerId){
        let wrapper=jQuery('article[container-id='+containerId+']');
        wrapper.find('[type=submit],button').not('[excontainer]').off('click').on('click',function(e){
            e.preventDefault();
            e.stopPropagation();
            submitForm(this,containerId);
        });
        RELOAD_TRIGGERS.forEach(function([elements,eventName,enterOnly]){
            // upload fields are handled by fileupload.js
            wrapper.find(elements).not('[excontainer]').not('.file-upload').off(eventName).on(eventName,function(e){
                if (enterOnly){
                    if (e.which!=13){return;}
                    e.preventDefault();
                    e.stopPropagation();
                }
                jQuery('button[container-id=btn-'+containerId+']').click();
            });
        });
    }
    function reloadContainer(containerId){
        var formData=new FormData();
        formData.append('function','container');
        formData.append('container-id',containerId);
        postRequest(containerId,formData);
        checkToolboxUpdate(containerId);
    }
    function submitForm(trigger,containerId){
        var formData=new FormData($('form')[0]);
        formData.append(trigger.name,trigger.value);
        formData.append('function','container');
        formData.append('container-id',containerId);
        postRequest(containerId,formData,true);
    }
    function postRequest(containerId,data,checkOthers=false){
        containerBusy(containerId,true);
        $.ajax({
            url:'js.php',
            type:'POST',
            data: data,
            cache: false,
            contentType: false,
            processData: false,
            dataType: 'text'
        }).done(function(response){
            let jsonResp;
            try{
                jsonResp=JSON.parse(response);
            } catch(e){
                jsonResp={'html':response};
            }
            jQuery('article[container-id='+containerId+']').replaceWith(jsonResp['html']);
            attachEventsToContainer(containerId);
            jQuery('[id=js-refresh]').click();
            if (checkOthers){checkOtherContainers(containerId);}
        }).fail(function(xhr){
            console.log(xhr.responseText);
        }).always(function(){
            containerBusy(containerId,false);
        });
    }

    /** Plots **/
    // delegated, so it also works for plots in containers loaded later
    jQuery(document).on('mouseenter','div.signal-bar',function(){
        hoveringSignalBar(this);
    });

    function hoveringSignalBar(bar){
        // get bar & plot id
        let barLeft=parseInt(jQuery(bar).css('left')),barBottom=parseInt(jQuery(bar).css('bottom')),barHeight=parseInt(jQuery(bar).css('height'));
        let plot=jQuery(bar).parent().first();
        let plotIdComps=jQuery(plot).attr('id').split('-');
        // get values
        jQuery('#'+plotIdComps[0]+'-label').text(jQuery(bar).attr('data-label'));
        var dateTime=formatTimeStamp(parseInt(jQuery(bar).attr('data-timestamp')),jQuery('#'+plotIdComps[0]+'-timezone').text());
        jQuery('#'+plotIdComps[0]+'-timestamp').text(dateTime);
        var value=jQuery(bar).attr('data-value');
        jQuery('#'+plotIdComps[0]+'-value').text(value);
        // get cursors
        let cursorX=jQuery(plot).children('.signal-cursor-x');
        let cursorY=jQuery(plot).children('.signal-cursor-y');
        jQuery(cursorX).fadeIn(100).css({'left':barLeft});
        if (value<0){
            jQuery(cursorY).fadeIn(100).css({'bottom':(barBottom)});
        } else {
            jQuery(cursorY).fadeIn(100).css({'bottom':(barBottom+barHeight)});
        }
    }

    /** TOOLBOX **/
    function checkToolboxUpdate(containerId){
        var needsUpdate=jQuery('details.toolbox').children('[container-id="'+containerId+'"]').length;
        if (needsUpdate>0){
            jQuery('details.toolbox').css({'z-index':'100'}).prop("open",true);
        }
    }

    let heartbeats=0;
    (function heartbeat(){
        setTimeout(heartbeat,100);
        heartbeats++;
        if (heartbeats%6===0){
            monitorNextContainer();
        }
        if (heartbeats%5===0){
            monitorFastContainers();
        }
    })();

    jQuery('[id=js-refresh]').on('click',function(element){
        attachMissingContainerEvents();
    });

});
