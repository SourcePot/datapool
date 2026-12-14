jQuery(document).ready(function(){

    // one queue for all upload fields, files are sent one after another
    const uploadQueue=[];
    // per upload button: {total, done, failed, msg}
    const uploadTotals={};
    let uploading=false;

    initFileUpload();

    function initFileUpload(){
        // addEventListener ignores a second registration of the same function
        jQuery('.file-upload[type=file]').each(function(){
            this.addEventListener('drop',handleFileEvent);
            this.addEventListener('change',handleFileEvent);
        });
    }

    function handleFileEvent(event){
        event.preventDefault();
        const input=event.currentTarget;
        const files=(event.type==='drop')?event.dataTransfer.files:input.files;
        if (!files || files.length===0){return;}
        const tagName=jQuery(input).attr('name').replace('[]','');
        const btnName=jQuery('[id='+jQuery(input).attr('trigger-id')+']').attr('name');
        if (!uploadTotals[btnName]){
            uploadTotals[btnName]={total:0,done:0,failed:0,msg:''};
        }
        for (const file of files){
            uploadQueue.push({file:file,tagName:tagName,btnName:btnName});
            uploadTotals[btnName].total++;
        }
        if (event.type==='change'){input.value='';}
        setProgress(btnName,0);
        if (!uploading){postNextFile();}
    }

    function postNextFile(){
        const job=uploadQueue.shift();
        if (job===undefined){
            uploading=false;
            uploadsFinished();
            return;
        }
        uploading=true;
        setInfo(job.btnName,'Uploading: '+job.file.name);
        const formData=new FormData();
        formData.append(job.tagName,job.file);
        formData.append(job.btnName,'');
        const xhr=new XMLHttpRequest();
        xhr.upload.addEventListener('progress',function(event){
            if (event.lengthComputable){
                setProgress(job.btnName,event.loaded/event.total);
            }
        });
        xhr.upload.addEventListener('load',function(){
            setInfo(job.btnName,'Processing: '+job.file.name);
        });
        xhr.addEventListener('loadend',function(){
            const error=uploadError(xhr);
            const totals=uploadTotals[job.btnName];
            totals.done++;
            if (error!==''){
                totals.failed++;
                totals.msg='"'+job.file.name+'": '+error;
            }
            setProgress(job.btnName,0);
            postNextFile();
        });
        xhr.open('POST','js.php');
        xhr.send(formData);
    }

    // returns an empty string on success, an error message otherwise
    function uploadError(xhr){
        if (xhr.status===0){return 'Connection failed or upload aborted';}
        if (xhr.status!==200){return 'Server error (HTTP '+xhr.status+')';}
        let answer=null;
        try {
            answer=JSON.parse(xhr.responseText);
        } catch (e) {
            return 'Invalid server answer';
        }
        if (!answer || !answer['upload']){return 'Upload not accepted by the server';}
        return (answer['upload']['ok']===true)?'':(answer['upload']['msg'] || 'Upload failed');
    }

    function uploadsFinished(){
        let failed=0;
        for (const btnName in uploadTotals){
            const totals=uploadTotals[btnName];
            if (totals.failed>0){
                failed+=totals.failed;
                setInfo(btnName,totals.failed+' of '+totals.total+' file(s) failed. Last error: '+totals.msg,true);
            }
            delete uploadTotals[btnName];
        }
        // keep error messages visible, otherwise show the uploaded files
        if (failed===0){
            jQuery('[id=page-refresh]').click();
        }
    }

    function setProgress(btnName,currentFileFraction){
        const totals=uploadTotals[btnName];
        const progress=document.getElementById(btnName+'_progress');
        if (!totals || !progress){return;}
        progress.value=Math.round(100*(totals.done+currentFileFraction)/totals.total);
    }

    function setInfo(btnName,text,isError=false){
        jQuery('[id='+btnName+'_info]').text(text).css('color',isError?'red':'');
    }

    jQuery('[id=js-refresh]').on('click',function(event){
        event.preventDefault();
        initFileUpload();
    });

});
