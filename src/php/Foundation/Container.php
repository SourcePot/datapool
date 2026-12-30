<?php
/*
* This file is part of the Datapool CMS package.
* @package Datapool
* @author Carsten Wallenhauer <admin@datapool.info>
* @copyright 2023 to today Carsten Wallenhauer
* @license https://www.gnu.org/licenses/agpl-3.0.html AGPL-v3
*/
declare(strict_types=1);

namespace SourcePot\Datapool\Foundation;

class Container{

    private const IMAGE_SHUFFLE_TILE_STYLE=['position'=>'absolute','top'=>0,'width'=>400,'height'=>400,'padding'=>0,'margin'=>0,'border'=>0,'overflow'=>'hidden'];

    private const JS_FUNCTION_WHITELIST=[
        'loadEntry'=>'SourcePot\Datapool\Tools\HTMLbuilder',
        'loadImage'=>'SourcePot\Datapool\Tools\MediaTools',
        'setCanvasElementStyle'=>'SourcePot\Datapool\Foundation\DataExplorer',
        'entryById'=>'SourcePot\Datapool\Foundation\Database',
        'getUserActions'=>'SourcePot\Datapool\Foundation\DataExplorer',
        'getDynamicStyle'=>'SourcePot\Datapool\Foundation\DataExplorer',
        'updateUserLocationHook'=>'SourcePot\Datapool\Tools\GeoTools',
    ];
    
    // Privileges required to add a comment to an entry; Read access to the entry is required too, Write access is not
    private const COMMENT_PRIVILEGES='ALL_MEMBER_R';

    private const MD_TEMPLATE="[//]: # (This a Markdown document)\n\n[//]: # (Use <img src=\"./assets/email.png\" style=\"float:none;\"> for the admin-email-address as image.)\n\n#Empty document...";

    private $oc=[];
    
    public function __construct(array $oc)
    {
        $this->oc=$oc;
    }

    public function loadOc(array $oc):void
    {
        $this->oc=$oc;
    }

    /**
    * Checks an uploaded file sent by fileupload.js and returns ['ok'=>bool,'msg'=>string]
    */
    private function uploadError(string $tagName):array
    {
        if (!isset($_SESSION['name2classFunction'][$tagName])){
            return ['ok'=>FALSE,'msg'=>'Upload form expired, please reload the page'];
        }
        foreach((array)($_FILES[$tagName]['error']??[]) as $errorCode){
            if (intval($errorCode)!==UPLOAD_ERR_OK){
                return ['ok'=>FALSE,'msg'=>$this->oc['SourcePot\Datapool\Foundation\Element']->fileErrorCode2str($errorCode)];
            }
        }
        return ['ok'=>TRUE,'msg'=>''];
    }

    private function getPostSupperGlobal():array
    {
        $post=$_POST;
        return $post;
    }

    public function jsCall(array $arr):array
    {
        $jsAnswer=[];
        $post=$this->getPostSupperGlobal();
        if (isset($post['function'])){
            if (strcmp($post['function'],'container')===0){
                $jsAnswer['html']=$this->container('','',[],[],[],$post['container-id'],TRUE);
            } else if (strcmp($post['function'],'containersMonitor')===0){
                // check several containers with one request, returns the ids of the containers that need a reload
                $jsAnswer['arr']=['outdated'=>$this->containersMonitor($post['container-ids']??[])];
            } else {
                if (isset(self::JS_FUNCTION_WHITELIST[$post['function']])){
                    $class=self::JS_FUNCTION_WHITELIST[$post['function']];
                    $function=$post['function'];
                    $jsAnswer['arr']=$this->oc[$class]->$function($post);
                } else {
                    // js requested function missing in WHITELIST
                    $this->oc['logger']->log('error','JS requested function "{function}" is not white listed',$post);
                }
            }
        } else if (!empty($_FILES)){
            $tagName=key($_FILES);
            // file upload widget request processing, the answer tells fileupload.js whether the upload was accepted
            $jsAnswer['upload']=$this->uploadError($tagName);
            if ($jsAnswer['upload']['ok'] && isset($_SESSION['name2classFunction'][$tagName])){
                $callingClass=$_SESSION['name2classFunction'][$tagName]['callingClass'];
                $callingFunction=$_SESSION['name2classFunction'][$tagName]['callingFunction'];
                $formData=$this->oc['SourcePot\Datapool\Foundation\Element']->formProcessing($callingClass,$callingFunction);
                if (isset($formData['formProcessingClass']) && isset($formData['formProcessingFunction']) && isset($formData['formProcessingArg'])){
                    $formProcessingClass=$formData['formProcessingClass'];
                    $formProcessingFunction=$formData['formProcessingFunction'];
                    $formProcessingArg=$formData['formProcessingArg'];
                    if (method_exists($formProcessingClass,$formProcessingFunction)){
                        $this->oc[$formProcessingClass]->$formProcessingFunction($formProcessingArg);
                    } else {
                        $context=['class'=>__CLASS__,'function'=>__FUNCTION__,'formProcessingClass'=>$formProcessingClass,'formProcessingFunction'=>$formProcessingFunction];
                        $this->oc['logger']->log('error','Function "{class} &rarr; {function}()" returns error: formProcessing-method deos not exist "{formProcessingClass} &rarr; {formProcessingFunction}(...)".',$context);
                    }
                }
            }
        } else if (intval($_SERVER['CONTENT_LENGTH']??0)>0 && str_starts_with(strval($_SERVER['CONTENT_TYPE']??''),'multipart/form-data')){
            // PHP drops $_POST and $_FILES completely if the request exceeds post_max_size
            $jsAnswer['upload']=['ok'=>FALSE,'msg'=>'The file exceeds the server limit (post_max_size = '.ini_get('post_max_size').')'];
        } else {
            // invalid request
        }
        $arr['page html']=json_encode($jsAnswer,JSON_INVALID_UTF8_IGNORE);
        return $arr;
    }

    public function container(string $key='',$function='',$selector=[],$settings=[],$wrapperSettings=[],$containerId=FALSE,$isJScall=FALSE):string
    {
        // This function provides a dynamic web-page container, it returns html-script.
        // The state of forms whithin the container is stored in  $_SESSION['Container'][$container-id]
        if ($isJScall){
            if (isset($_SESSION['container store'][$containerId]['callJScount'])){
                $_SESSION['container store'][$containerId]['callJScount']++;
            } else {
                $_SESSION['container store'][$containerId]['callJScount']=1;
            }
            $function=$_SESSION['container store'][$containerId]['function'];
            $containerId=$_SESSION['container store'][$containerId]['callingFunction'];
            $settings=$_SESSION['container store'][$containerId]['settings'];
            $wrapperSettings=$_SESSION['container store'][$containerId]['wrapperSettings'];
        } else {
            $containerId=hash('sha256',$key);
            if (isset($_SESSION['container store'][$containerId]['callPageCount'])){
                $_SESSION['container store'][$containerId]['callPageCount']++;
            } else {
                $_SESSION['container store'][$containerId]['callPageCount']=1;
            }
            $_SESSION['container store'][$containerId]['callingClass']=__CLASS__;
            $_SESSION['container store'][$containerId]['callingFunction']=$containerId;
            $_SESSION['container store'][$containerId]['containerId']=$containerId;
            $_SESSION['container store'][$containerId]['function']=$function;
            $_SESSION['container store'][$containerId]['selector']=$selector;
            $_SESSION['container store'][$containerId]['containerKey']=$key;
            //if (!isset($_SESSION['container store'][$containerId]['settings'])){
                $_SESSION['container store'][$containerId]['settings']=$settings;
            //}
            $_SESSION['container store'][$containerId]['wrapperSettings']=$wrapperSettings;
            $this->containerMonitor($containerId,$selector);
        }
        if (!method_exists($this,strval($function))){
            return 'Container method "'.strval($function).'" missing...';
        }
        $html='<div busy-id="busy-'.$containerId.'" class="container-busy"></div>';
        $return=$this->$function($_SESSION['container store'][$containerId]);
        if (empty($return['html'])){
            return '';
        }
        $html.=$return['html'];
        if (isset($return['wrapperSettings'])){
            $wrapperSettings=array_merge($wrapperSettings,$return['wrapperSettings']);
        }
        if (isset($return['settings'])){
            $_SESSION['container store'][$containerId]['settings']=array_replace_recursive($_SESSION['container store'][$containerId]['settings'],$return['settings']);
        }
        if (!empty($wrapperSettings['hideReloadBtn'])){
            $reloadBtnStyle['display']='none';
        }
        $reloadBtnArr=['tag'=>'button','type'=>'submit','element-content'=>'&orarr;','class'=>'reload-btn','container-id'=>'btn-'.$containerId,'style'=>$reloadBtnStyle??[],'key'=>['reloadBtnArr'],'callingClass'=>__CLASS__,'callingFunction'=>$containerId,'keep-element-content'=>TRUE];
        $html.=$this->oc['SourcePot\Datapool\Foundation\Element']->element($reloadBtnArr);
        // add wrappers
        if (isset($wrapperSettings['html'])){
            $htmlSuffix=$wrapperSettings['html'];
            unset($wrapperSettings['html']);
        } else {
            $htmlSuffix='';
        }
        $wrapperDiv=$wrapperSettings;
        $wrapperDiv['tag']='article';
        $wrapperDiv['container-id']=$containerId;
        $wrapperDiv['element-content']=$html.$htmlSuffix;
        $wrapperDiv['keep-element-content']=TRUE;
        $html=$this->oc['SourcePot\Datapool\Foundation\Element']->element($wrapperDiv);
        return $html;
    }

    private const CONTAINERS_MONITOR_MAX=100;

    private function containersMonitor($containerIds):array
    {
        $outdated=[];
        if (!is_array($containerIds)){
            return $outdated;
        }
        foreach(array_slice(array_unique($containerIds),0,self::CONTAINERS_MONITOR_MAX) as $containerId){
            if (!is_string($containerId) || !isset($_SESSION['container monitor'][$containerId])){continue;}
            if (!$this->containerMonitor($containerId)){
                $outdated[]=$containerId;
            }
        }
        return $outdated;
    }

    private function containerMonitor(string $containerId,$registerSelector=FALSE):bool
    {
        if ($registerSelector===FALSE){
            // check if data selected by registered selector for the selected container has changed
            if (!isset($_SESSION['container monitor'][$containerId])){return TRUE;}
            $isUpToDate=TRUE;
            if (!empty($_SESSION['container monitor'][$containerId]['selector']['refreshInterval'])){
                $isUpToDate=((time()-$_SESSION['container monitor'][$containerId]['refreshed'])<$_SESSION['container monitor'][$containerId]['selector']['refreshInterval']);
            }
            $newHash=$this->selector2hash($_SESSION['container monitor'][$containerId]['selector']);
            if (strcmp($_SESSION['container monitor'][$containerId]['hash'],$newHash)===0 && $isUpToDate){
                // no change detected
                return TRUE;
            } else {
                // change detected
                $_SESSION['container monitor'][$containerId]['containerId']=$containerId;
                $_SESSION['container monitor'][$containerId]['hash']=$newHash;
                $_SESSION['container monitor'][$containerId]['refreshed']=time();
                return !empty($_SESSION['container monitor'][$containerId]['selector']['disableAutoRefresh']);
            }
        } else {
            // register the the selector
            $_SESSION['container monitor'][$containerId]=['hash'=>$this->selector2hash($registerSelector),'selector'=>$registerSelector,'containerId'=>$containerId,'refreshed'=>time()];
        }
        return TRUE;
    }
    
    private function selector2hash($registerSelector):string
    {
        if (empty($registerSelector['Source'])){return 'SKIP';}
        if (!empty($GLOBALS['dbInfo'][$registerSelector['Source']]['Name']['skipContainerMonitor'])){return 'SKIP';}
        //
        if (isset($registerSelector['isSystemCall'])){$isSystemCall=$registerSelector['isSystemCall'];} else {$isSystemCall=FALSE;}
        if (isset($registerSelector['rightType'])){$rightType=$registerSelector['rightType'];} else {$rightType='Read';}
        if (isset($registerSelector['orderBy'])){$orderBy=$registerSelector['orderBy'];} else {$orderBy=FALSE;}
        if (isset($registerSelector['isAsc'])){$isAsc=$registerSelector['isAsc'];} else {$isAsc=FALSE;}
        if (isset($registerSelector['limit'])){$limit=$registerSelector['limit'];} else {$limit=FALSE;}
        if (isset($registerSelector['offset'])){$offset=$registerSelector['offset'];} else {$offset=FALSE;}
        if (isset($registerSelector['selectExprArr'])){$selectExprArr=$registerSelector['selectExprArr'];} else {$selectExprArr=[];}
        $hash='';
        foreach($this->oc['SourcePot\Datapool\Foundation\Database']->entryIterator($registerSelector,$isSystemCall,$rightType,$orderBy,$isAsc,$limit,$offset,$selectExprArr,TRUE) as $row){
            $hash=$row['hash'];
        }
        return strval($hash);
    }
    
    // Standard html widgets emploeyed by the container method

    public function generic(array $arr):array
    {
        // This method provides a generic container widget
        if (!isset($arr['html'])){$arr['html']='';}
        if (empty($arr['settings']['method']) || empty($arr['settings']['classWithNamespace'])){
            $arr['html'].='Generic container called without required settings "method" or "classWithNamespace".';
        } else if (method_exists($arr['settings']['classWithNamespace'],$arr['settings']['method'])){
            $method=$arr['settings']['method'];
            if (isset($this->oc[$arr['settings']['classWithNamespace']])){
                $arr=$this->oc[$arr['settings']['classWithNamespace']]->$method($arr);
            } else {
                $arr['html'].='Method '.__FUNCTION__.' failed to call '.$arr['settings']['classWithNamespace'].'::'.$method.'(arr). Maybe objectList.csv is not up-to-date.';
            }
        } else {
            $msg='Generic container called with with invalid method setting. Check container settings "classWithNamespace"='.$arr['settings']['classWithNamespace'].' and/or "method"='.$arr['settings']['method'].'.';    
            $arr['html'].=$this->oc['SourcePot\Datapool\Tools\HTMLbuilder']->traceHtml($msg);
        }
        return $arr;
    }
    
    public function mdContainer(array $arr)
    {
        // copy to other languages form
        $btnHtml=$this->oc['SourcePot\Datapool\Foundation\Element']->element(['tag'=>'button','element-content'=>'Copy','title'=>'Copy to all other available languages','hasCover'=>TRUE,'style'=>[],'key'=>['copy'],'callingClass'=>$arr['callingClass'],'callingFunction'=>$arr['callingFunction']]);
        $btnHtml.=$this->oc['SourcePot\Datapool\Foundation\Element']->element(['tag'=>'button','element-content'=>'Reset','title'=>'Replave by template','hasCover'=>TRUE,'style'=>[],'key'=>['reset'],'callingClass'=>$arr['callingClass'],'callingFunction'=>$arr['callingFunction']]);
        $formData=$this->oc['SourcePot\Datapool\Foundation\Element']->formProcessing($arr['callingClass'],$arr['callingFunction']);
        // updateDoc() writes as system call, i.e. the rights for the copy and reset commands need to be checked here
        $isContentAdmin=$this->oc['SourcePot\Datapool\Foundation\Access']->isContentAdmin();
        $copy=$isContentAdmin && isset($formData['cmd']['copy']);
        $reset=$isContentAdmin && isset($formData['cmd']['reset']);
        $arr['selector']=$this->updateDoc($arr['selector'],$copy,$reset);
        // create first md-entry if none exists and provide preview 
        $arr['settings']=['style'=>['width'=>'100vw','max-width'=>'100%']];
        if ($isContentAdmin){
            $arr['html']=$btnHtml;
        }
        $arr=$this->oc['SourcePot\Datapool\Tools\MediaTools']->getPreview($arr);
        return $arr;
    }

    private function updateDoc($entry,bool $copy=FALSE, bool $reset=FALSE):array
    {
        $mdTemplate=$entry['md']??self::MD_TEMPLATE;
        $context=['class'=>__CLASS__,'function'=>__FUNCTION__,'type'=>($copy)?'copied':'updated','currentLanguage'=>$this->oc['SourcePot\Datapool\Foundation\Dictionary']->getLanguageCode()];
        // create entry and safe file content
        // make current language, first language of available languages
        $anyUpdate=FALSE;
        $lngCodes=[$context['currentLanguage']=>\SourcePot\Datapool\Foundation\Dictionary::LANGUAGE_CODES[$context['currentLanguage']]];
        $lngCodes+=\SourcePot\Datapool\Foundation\Dictionary::LANGUAGE_CODES;
        foreach($lngCodes as $lngCode=>$language){
            $entry['EntryId']=NULL;
            $entry=$this->oc['SourcePot\Datapool\Tools\MiscTools']->arr2selector($entry,['app'=>'','Source'=>FALSE,'EntryId'=>FALSE,'Group'=>FALSE,'Folder'=>FALSE,'Name'=>FALSE,'Type'=>FALSE]);
            $entry=array_merge($entry,['Expires'=>\SourcePot\Datapool\Root::NULL_DATE,'Owner'=>'SYSTEM','Read'=>'ALL_R','Write'=>'ALL_CONTENTADMIN_R']);
            $entry=$this->oc['SourcePot\Datapool\Foundation\Access']->addRights($entry,$entry['Read'],$entry['Write']);
            $entry['Params']['File']=['UploaderId'=>'SYSTEM','UploaderName'=>'System','Extension'=>'md','MIME-Type'=>'text/plain'];
            $entry=$this->oc['SourcePot\Datapool\Foundation\Database']->addType2entry($entry,$lngCode);
            $entry=$this->oc['SourcePot\Datapool\Tools\MiscTools']->addEntryId($entry,['Source','Group','Folder','Name','Type'],'0','',TRUE);
            // get file content
            $fileName=$this->oc['SourcePot\Datapool\Foundation\Filespace']->selector2file($entry);
            if (!empty($fileContent) && $copy){
                $newContent=TRUE;
            } else if (is_file($fileName)){
                $fileContent=file_get_contents($fileName);
                $newContent=(($lngCode!==$context['currentLanguage']) && $copy);
            } else {
                $newContent=TRUE;
            }
            if ($reset && $lngCode===$context['currentLanguage']){
                $newContent=TRUE;
                $fileContent=$mdTemplate;
            }
            // update entry
            $entry['Params']['File']['Name']=$entry['EntryId'].'.md';
            if ($newContent){
                $anyUpdate=TRUE;
                $entry=$this->oc['SourcePot\Datapool\Foundation\Database']->updateEntry($entry,TRUE);
                $success=file_put_contents($fileName,$fileContent??$mdTemplate);
                $info=(boolval($success??FALSE))?('updated'):('failed');
            } else {
                $info='skipped';
            }
            $context['languages']=(isset($context['languages']))?($context['languages'].', '.$lngCode.' ('.$info.')'):($lngCode.' ('.$info.')');
            $returnEntry=$returnEntry??$entry;
        }
        if ($anyUpdate){
            $this->oc['logger']->log('info','Function "{class} &rarr; {function}()" base language "{currentLanguage}"; "{type}" Markdown content for the following languages "{languages}"',$context);            
        }
        return $returnEntry;
    }
    
    public function entryEditor(array $arr):array
    {
        $arr['selector']=$this->oc['SourcePot\Datapool\Foundation\Database']->entryById($arr['selector']);
        if (empty($arr['selector'])){return $arr;}
        if (!isset($_SESSION[__CLASS__][__FUNCTION__][$arr['containerId']])){$_SESSION[__CLASS__][__FUNCTION__][$arr['containerId']]=$arr['settings'];}
        $settings=$_SESSION[__CLASS__][__FUNCTION__][$arr['containerId']];
        if (!isset($arr['html'])){$arr['html']='';}
        $tableInfo=$this->oc['SourcePot\Datapool\Foundation\Database']->getEntryTemplate($arr['selector']['Source']);
        $entryCanWrite=!empty($this->oc['SourcePot\Datapool\Foundation\Access']->access($arr['selector'],'Write'));
        if (empty($arr['selector'])){
            $arr['html'].=$this->oc['SourcePot\Datapool\Foundation\Element']->element(['tag'=>'p','element-content'=>'No entry found with the selector provided']);
        } else {
            $S=\SourcePot\Datapool\Root::ONEDIMSEPARATOR;
            $formData=$this->oc['SourcePot\Datapool\Foundation\Element']->formProcessing($arr['callingClass'],$arr['callingFunction']);
            if (!empty($formData['cmd'])){
                if (isset($formData['cmd']['Upload'])){
                    $fileArr=current(current($formData['files']));
                    $entry=$this->oc['SourcePot\Datapool\Foundation\Filespace']->fileUpload2entry($fileArr,$arr['selector']);
                } else if (isset($formData['cmd']['stepIn'])){
                    if (empty($settings['selectorKey'])){$selectorKeyComps=[];} else {$selectorKeyComps=explode($S,$settings['selectorKey']);}
                    $selectorKeyComps[]=key($formData['cmd']['stepIn']);
                    $settings['selectorKey']=implode($S,$selectorKeyComps);
                } else if (isset($formData['cmd']['setSelectorKey'])){
                    $settings['selectorKey']=key($formData['cmd']['setSelectorKey']);
                } else if (isset($formData['cmd']['deleteKey'])){
                    $arr['selector']=$this->oc['SourcePot\Datapool\Tools\MiscTools']->arrDeleteKeyByFlatKey($arr['selector'],key($formData['cmd']['deleteKey']));
                    $arr['selector']=$this->oc['SourcePot\Datapool\Foundation\Database']->updateEntry($arr['selector']);
                } else if (isset($formData['cmd']['addValue'])){
                    if (empty($formData['val']['newKey'])){
                        $this->oc['logger']->log('notice','Empty key is not allowed when adding a value',$arr);
                    } else {
                        $flatKey=$formData['cmd']['addValue'].$S.$formData['val']['newKey'];
                        $arr['selector']=$this->oc['SourcePot\Datapool\Tools\MiscTools']->arrUpdateKeyByFlatKey($arr['selector'],$flatKey,'Enter new value here ...');
                        $arr['selector']=$this->oc['SourcePot\Datapool\Foundation\Database']->updateEntry($arr['selector']);
                    }
                } else if (isset($formData['cmd']['addArr'])){
                    if (empty($formData['val']['newKey'])){
                        $this->oc['logger']->log('notice','Empty key is not allowed when adding an array',$arr);
                    } else {
                        $flatKey=$formData['cmd']['addArr'].$S.$formData['val']['newKey'].$S.'...';
                        $arr['selector']=$this->oc['SourcePot\Datapool\Tools\MiscTools']->arrUpdateKeyByFlatKey($arr['selector'],$flatKey,'to be deleted');
                        $arr['selector']=$this->oc['SourcePot\Datapool\Foundation\Database']->updateEntry($arr['selector']);
                    }
                } else if (isset($formData['cmd']['save']) || isset($formData['cmd']['reloadBtnArr'])){
                    $arr['selector']=array_replace_recursive($arr['selector'],$formData['val']);
                    $arr['selector']=$this->oc['SourcePot\Datapool\Foundation\Database']->updateEntry($arr['selector']);
                } else {
                    
                }
                $_SESSION[__CLASS__][__FUNCTION__][$arr['containerId']]=$settings;
            }
            $navHtml='';
            if (empty($settings['selectorKey'])){$selectorKeyComps=[];} else {$selectorKeyComps=explode($S,$settings['selectorKey']);}
            $level=count($selectorKeyComps);
            while(count($selectorKeyComps)>0){
                $key=array_pop($selectorKeyComps);
                $btnArrKey=implode($S,$selectorKeyComps);
                $element=['tag'=>'button','element-content'=>$key.' &rarr;','key'=>['setSelectorKey',$btnArrKey],'keep-element-content'=>TRUE,'callingClass'=>$arr['callingClass'],'callingFunction'=>$arr['callingFunction']];
                $element['style']=['font-size'=>'0.9rem','line-height'=>'1.5rem'];
                $navHtml=$this->oc['SourcePot\Datapool\Foundation\Element']->element($element).$navHtml;
            }
            // create table matrix
            $btnsHtml='';
            if ($entryCanWrite){
                $btnsHtml.=$this->oc['SourcePot\Datapool\Foundation\Element']->element(['tag'=>'button','element-content'=>'&check;','keep-element-content'=>TRUE,'key'=>['save'],'value'=>'save','title'=>'Save','callingClass'=>$arr['callingClass'],'callingFunction'=>$arr['callingFunction']]);
            }
            $btnArr=$arr;
            $btnArr['cmd']='download';
            $btnsHtml.=$this->oc['SourcePot\Datapool\Tools\HTMLbuilder']->btn($btnArr);
            $matrix=['Nav'=>['value'=>$navHtml,'cmd'=>$btnsHtml]];
            if (!isset($settings['selectorKey'])){
                $settings['selectorKey']='';
            }
            $flatEntry=$this->oc['SourcePot\Datapool\Tools\MiscTools']->arr2flat($arr['selector']);
            foreach($flatEntry as $flatKey=>$value){
                if (mb_strpos($flatKey,$settings['selectorKey'])!==0){continue;}
                $flatKeyComps=explode($S,$flatKey);
                if (!isset($tableInfo[$flatKeyComps[0]])){continue;}
                if (is_object($value)){$value='{object}';}
                if (empty($settings['selectorKey'])){
                    $subFlatKey=str_replace($settings['selectorKey'],'',$flatKey);
                } else {
                    $subFlatKey=str_replace($settings['selectorKey'].$S,'',$flatKey);
                }
                $subFlatKeyComps=explode($S,$subFlatKey);
                $valueHtml='';
                if (count($subFlatKeyComps)>1 || ($value==='{}' && $level===0)){
                    // value is array
                    $element=['tag'=>'button','element-content'=>'{...}','callingClass'=>$arr['callingClass'],'callingFunction'=>$arr['callingFunction']];
                    $element['key']=['stepIn',$subFlatKeyComps[0]];
                    $valueHtml=$this->oc['SourcePot\Datapool\Foundation\Element']->element($element);
                } else if ($value==='{}' && $level>0){
                    continue;
                } else {
                    // non-array value
                    $element=$this->oc['SourcePot\Datapool\Foundation\Definitions']->selectorKey2element($arr['selector'],$flatKey,$value,$arr['callingClass'],$arr['callingFunction']);
                    if (empty($element)){
                        $valueHtml='';
                    } else if (is_array($element)){
                        $element['excontainer']=TRUE;
                        $element['callingClass']=$arr['callingClass'];
                        $element['callingFunction']=$arr['callingFunction'];
                        $valueHtml=$this->oc['SourcePot\Datapool\Foundation\Element']->element($element);
                    } else {
                        $valueHtml=$element;
                    }
                }
                $cmdHtml='';
                if (count($flatKeyComps)>1 && $level>0 && $entryCanWrite){
                    $deleteKey=$settings['selectorKey'].$S.$subFlatKeyComps[0];
                    $element=['tag'=>'button','element-content'=>'&xcup;','key'=>['deleteKey',$deleteKey],'hasCover'=>TRUE,'title'=>'Delete key','keep-element-content'=>TRUE,'callingClass'=>$arr['callingClass'],'callingFunction'=>$arr['callingFunction']];
                    $cmdHtml=$this->oc['SourcePot\Datapool\Foundation\Element']->element($element);
                }
                $label=array_shift($subFlatKeyComps);
                $matrix[$label]=['value'=>$valueHtml,'cmd'=>$cmdHtml];
            } // loop through flat array
            if ($level>0 && $entryCanWrite){
                $flatKey=$settings['selectorKey'];
                $element=['tag'=>'input','type'=>'text','key'=>['newKey'],'value'=>'','style'=>['color'=>'#fff','background-color'=>'#1b7e2b'],'excontainer'=>TRUE,'callingClass'=>$arr['callingClass'],'callingFunction'=>$arr['callingFunction']];
                $valueHtml=$this->oc['SourcePot\Datapool\Foundation\Element']->element($element);
                $element=['tag'=>'button','element-content'=>'...','key'=>['addValue'],'value'=>$flatKey,'title'=>'Add value','callingClass'=>$arr['callingClass'],'callingFunction'=>$arr['callingFunction']];
                $cmdHtml=$this->oc['SourcePot\Datapool\Foundation\Element']->element($element);
                $element=['tag'=>'button','element-content'=>'{...}','key'=>['addArr'],'value'=>$flatKey,'title'=>'Add array','callingClass'=>$arr['callingClass'],'callingFunction'=>$arr['callingFunction']];
                $cmdHtml.=$this->oc['SourcePot\Datapool\Foundation\Element']->element($element);
                $matrix['<i>Add</i>']=['value'=>$valueHtml,'cmd'=>$cmdHtml];
            }
            $arr['html'].=$this->oc['SourcePot\Datapool\Tools\HTMLbuilder']->table(['matrix'=>$matrix,'hideHeader'=>TRUE,'hideKeys'=>FALSE,'keep-element-content'=>TRUE,'caption'=>$arr['selector']['Name']]);
            if ($level==0 && empty($arr['settings']['hideEntryControls'])){
                $arr['hideKeys']=TRUE;
                $arr['html'].=$this->oc['SourcePot\Datapool\Tools\HTMLbuilder']->entryControls(['selector'=>$arr['selector']]);
            }
        }
        return $arr;        
    }
    
    private function entryList(array $arr,):array
    {
        $S=\SourcePot\Datapool\Root::ONEDIMSEPARATOR;
        $SettingsTemplate=[
            'columns'=>[['Column'=>'Name','Filter'=>'']],
            'isSystemCall'=>FALSE,
            'orderBy'=>'Name',
            'isAsc'=>TRUE,
            'limit'=>10,
            'offset'=>FALSE
        ];
        $arr['html']=(isset($arr['html']))?$arr['html']:'';
        $_SESSION[__CLASS__][__FUNCTION__][$arr['containerId']]=(isset($_SESSION[__CLASS__][__FUNCTION__][$arr['containerId']]))?$_SESSION[__CLASS__][__FUNCTION__][$arr['containerId']]:$arr['settings'];
        // get settings
        $settings=array_replace_recursive($SettingsTemplate,$_SESSION[__CLASS__][__FUNCTION__][$arr['containerId']]);
        // form processing
        $formData=$this->oc['SourcePot\Datapool\Foundation\Element']->formProcessing($arr['callingClass'],$arr['callingFunction']);
        if (!empty($formData['cmd'])){
            // update from form values
            $settings=array_replace_recursive($settings,$formData['val']);
            // command processing
            if (isset($formData['cmd']['addColumn'])){
                $settings['columns'][]=['Column'=>'EntryId','Filter'=>''];
            } else if (isset($formData['cmd']['removeColumn'])){
                $key2remove=key($formData['cmd']['removeColumn']);
                unset($settings['columns'][$key2remove]);
            } else if (isset($formData['cmd']['desc'])){
                $settings['orderBy']=key($formData['cmd']['desc']);
                $settings['isAsc']=FALSE;
            } else if (isset($formData['cmd']['asc'])){
                $settings['orderBy']=key($formData['cmd']['asc']);
                $settings['isAsc']=TRUE;
            }
            $_SESSION[__CLASS__][__FUNCTION__][$arr['containerId']]=$settings;
        }
        // add column button
        $element=['tag'=>'button','element-content'=>'+','key'=>['addColumn'],'value'=>'add','title'=>'Add column','callingClass'=>$arr['callingClass'],'callingFunction'=>$arr['callingFunction']];
        $addColoumnBtn=$this->oc['SourcePot\Datapool\Foundation\Element']->element($element);
        $settings['columns'][]=['Column'=>$addColoumnBtn,'Filter'=>FALSE];
        // get selector
        $filterSkipped=FALSE;
        $selector=$this->selectorFromSetting($arr['selector'],$settings,FALSE);
        $rowCount=$this->oc['SourcePot\Datapool\Foundation\Database']->getRowCount($selector,$settings['isSystemCall']);
        if (empty($rowCount)){
            $selector=$this->selectorFromSetting($arr['selector'],$settings,TRUE);
            $rowCount=$this->oc['SourcePot\Datapool\Foundation\Database']->getRowCount($selector,$settings['isSystemCall']);
            $filterSkipped=TRUE;
        }
        $csvMatrix=[];
        if ($rowCount<=$settings['offset']){$settings['offset']=0;}
        if (!empty($rowCount)){
            // create html
            $entryTemplate=$this->oc['SourcePot\Datapool\Foundation\Database']->getEntryTemplate($selector['Source']);
            $filterKey='Filter';
            $matrix=[];
            foreach($this->oc['SourcePot\Datapool\Foundation\Database']->entryIterator($selector,$settings['isSystemCall'],'Read',$settings['orderBy'],$settings['isAsc'],$settings['limit'],$settings['offset'],[],TRUE,FALSE) as $entry){
                $rowIndex=$entry['rowIndex']+intval($settings['offset'])+1;
                $flatEntry=$this->oc['SourcePot\Datapool\Tools\MiscTools']->arr2flat($entry);
                // setting up
                foreach($settings['columns'] as $columnIndex=>$cntrArr){
                    $column=explode($S,$cntrArr['Column']);
                    $column=array_shift($column);
                    // columns selector row
                    $matrix['Columns'][$columnIndex]='';
                    if ($cntrArr['Filter']===FALSE){
                        // add column button
                        $matrix['Columns'][$columnIndex]=$cntrArr['Column'];
                        $matrix[$filterKey][$columnIndex]='';
                        $cntrArr=$arr;
                        $cntrArr['callingFunction']=__FUNCTION__;
                        $cntrArr['selector']=$entry;
                        $matrix[$rowIndex][$columnIndex]=$this->oc['SourcePot\Datapool\Tools\HTMLbuilder']->entryControls($cntrArr);
                    } else {
                        $matrix[$filterKey][$columnIndex]='';
                        // filter text field and orderBy
                        if (isset($entryTemplate[$column])){
                            if ($filterSkipped && !empty($cntrArr['Filter'])){$style=['color'=>'#fff','background-color'=>'#a00'];} else {$style=[];}
                            $filterTextField=$this->oc['SourcePot\Datapool\Foundation\Element']->element(['tag'=>'input','type'=>'text','title'=>'Filter list','style'=>$style,'value'=>$cntrArr['Filter'],'key'=>['columns',$columnIndex,'Filter'],'callingClass'=>$arr['callingClass'],'callingFunction'=>$arr['callingFunction']]);
                            // "order by"-buttons
                            if (strcmp(strval($settings['orderBy']),$column)===0){$styleBtnSetting=['color'=>'#fff','background-color'=>'#a00'];} else {$styleBtnSetting=[];}
                            if ($settings['isAsc']){$style=$styleBtnSetting;} else {$style=[];}
                            $element=['tag'=>'button','element-content'=>'&#9650;','key'=>['asc',$column],'value'=>$columnIndex,'style'=>['padding'=>'0','line-height'=>'1em','font-size'=>'1.5em'],'title'=>'Order ascending','keep-element-content'=>TRUE,'callingClass'=>$arr['callingClass'],'style'=>$style,'callingFunction'=>$arr['callingFunction']];
                            $matrix[$filterKey][$columnIndex].=$this->oc['SourcePot\Datapool\Foundation\Element']->element($element);
                            $matrix[$filterKey][$columnIndex].=$filterTextField;
                            if (!$settings['isAsc']){$style=$styleBtnSetting;} else {$style=[];}
                            $element=['tag'=>'button','element-content'=>'&#9660;','key'=>['desc',$column],'value'=>$columnIndex,'style'=>['padding'=>'0','line-height'=>'1em','font-size'=>'1.5em'],'title'=>'Order descending','keep-element-content'=>TRUE,'callingClass'=>$arr['callingClass'],'style'=>$style,'callingFunction'=>$arr['callingFunction']];
                            $matrix[$filterKey][$columnIndex].=$this->oc['SourcePot\Datapool\Foundation\Element']->element($element);
                        }
                        // column selector
                        $keySelectArr=$flatEntry+['value'=>$cntrArr['Column'],'addParentKeys'=>TRUE,'keep-element-content'=>TRUE,'key'=>['columns',$columnIndex,'Column'],'title'=>'Select column or field','style'=>[],'callingClass'=>$arr['callingClass'],'callingFunction'=>$arr['callingFunction']];
                        $matrix['Columns'][$columnIndex]=$this->oc['SourcePot\Datapool\Tools\HTMLbuilder']->keySelect($keySelectArr);
                        // remove column button
                        if ($columnIndex>0){
                            $element=['tag'=>'button','element-content'=>'&xcup;','keep-element-content'=>TRUE,'key'=>['removeColumn',$columnIndex],'value'=>'remove','hasCover'=>TRUE,'style'=>[],'title'=>'Remove column','callingClass'=>$arr['callingClass'],'callingFunction'=>$arr['callingFunction']];
                            $matrix['Columns'][$columnIndex].=$this->oc['SourcePot\Datapool\Foundation\Element']->element($element);
                        }
                        $matrix['Columns'][$columnIndex]=$this->oc['SourcePot\Datapool\Foundation\Element']->element(['tag'=>'div','element-content'=>$matrix['Columns'][$columnIndex],'keep-element-content'=>TRUE,'style'=>['width'=>'max-content']]);
                        // present table cell value
                        $subMatix=[];
                        foreach($flatEntry as $flatColumnKey=>$value){
                            if (strpos($flatColumnKey,$cntrArr['Column'])!==0){
                                continue;
                            }
                            $key=str_replace($cntrArr['Column'].\SourcePot\Datapool\Root::ONEDIMSEPARATOR,'',$flatColumnKey);
                            $key=str_replace($cntrArr['Column'],'',$key);
                            $subMatix[$key]=$value;
                        }
                        $csvKey=str_replace(\SourcePot\Datapool\Root::ONEDIMSEPARATOR,' → ',$cntrArr['Column']);
                        if (count($subMatix)<2){
                            $subMatix=current($subMatix);
                            $csvMatrix[$rowIndex][$csvKey]=$subMatix;
                        } else {
                            $subMatix=$this->oc['SourcePot\Datapool\Tools\MiscTools']->flat2arr($subMatix);
                            $csvMatrix[$rowIndex][$csvKey]=$this->oc['SourcePot\Datapool\Tools\MiscTools']->arr2json($subMatix);
                        }
                        // table cell presentation of right bearing value
                        if (strpos($cntrArr['Column'],'Read')!==FALSE || strpos($cntrArr['Column'],'Write')!==FALSE || strpos($cntrArr['Column'],'Privileges')!==FALSE){
                            $rightsArr=['callingClass'=>__CLASS__,'callingFunction'=>__FUNCTION__,'selector'=>$entry];
                            $matrix[$rowIndex][$columnIndex]=$this->oc['SourcePot\Datapool\Foundation\Access']->rightsHtml($rightsArr,$cntrArr['Column']);
                        } else {
                            $matrix[$rowIndex][$columnIndex]=$this->oc['SourcePot\Datapool\Tools\HTMLbuilder']->value2tableCellContent($subMatix,[]);
                        }
                        // table row marking
                        $class=$this->oc['SourcePot\Datapool\Root']->source2class($arr['selector']['Source']);
                        $pageStateSelector=$this->oc['SourcePot\Datapool\Tools\NetworkTools']->getPageState($arr['selector']['app']??$class);
                        if ($entry['Source']===$pageStateSelector['Source'] && $entry['EntryId']===(isset($pageStateSelector['EntryId'])?$pageStateSelector['EntryId']:'')){
                            $matrix[$rowIndex]['trStyle']=['background-color'=>'var(--bgMenu)'];
                        }
                        // fine filter rows
                        if (stripos(strval($flatEntry[$cntrArr['Column']]??''),strval($cntrArr['Filter']?:$flatEntry[$cntrArr['Column']]??''))===FALSE){
                            unset($matrix[$rowIndex]);
                            $rowCount--;
                            continue 2;
                        }
                    }
                } // end of loop through columns
            } // end of loop through entries
            foreach($settings['columns'] as $columnIndex=>$cntrArr){
                if ($cntrArr['Filter']===FALSE){
                    $matrix['Limit, offset'][$columnIndex]='';
                } else if ($columnIndex===0){
                    $options=[5=>'5',10=>'10',25=>'25',50=>'50',100=>'100',200=>'200'];
                    $matrix['Limit, offset'][$columnIndex]=$this->oc['SourcePot\Datapool\Tools\HTMLbuilder']->select(['options'=>$options,'key'=>['limit'],'value'=>$settings['limit'],'title'=>'Rows to show','callingClass'=>$arr['callingClass'],'callingFunction'=>$arr['callingFunction']]);
                    $matrix['Limit, offset'][$columnIndex].=$this->getOffsetSelector($arr,$settings,$rowCount);
                    $matrix['Limit, offset'][$columnIndex].=$this->oc['SourcePot\Datapool\Tools\XLStools']->matrix2spreadsheetDownload($csvMatrix);
                } else {
                    $matrix['Limit, offset'][$columnIndex]='';
                }
            }
            $caption=$arr['containerKey'];
            $caption.=' ('.$rowCount.')';
            $arr['html'].=$this->oc['SourcePot\Datapool\Tools\HTMLbuilder']->table(['matrix'=>$matrix,'hideHeader'=>TRUE,'hideKeys'=>TRUE,'keep-element-content'=>TRUE,'caption'=>$caption]);
        }
        return $arr;        
    }
    
    private function getOffsetSelector(array $arr,array $settings,int $rowCount):string
    {
        $limit=intval($settings['limit'])?:5;
        if ($rowCount<=$limit){return '';}
        $options=[];
        $optionCount=ceil($rowCount/$limit);
        for($index=0;$index<$optionCount;$index++){
            $offset=$index*$limit;
            $upperOffset=$offset+$limit;
            $options[$offset]=strval($offset+1).'...'.strval(($upperOffset>$rowCount)?$rowCount:$upperOffset);
        }
        $html=$this->oc['SourcePot\Datapool\Tools\HTMLbuilder']->select(['options'=>$options,'key'=>['offset'],'value'=>$settings['offset'],'title'=>'Offset from which rows will be shown','callingClass'=>$arr['callingClass'],'callingFunction'=>$arr['callingFunction']]);
        return $html;
    }

    private function selectorFromSetting(array $selector,array $settings,bool $resetFilter=FALSE):array
    {
        // This function is a suporting function for entryList() only.
        // It has no further use.
        $S=\SourcePot\Datapool\Root::ONEDIMSEPARATOR;
        foreach($settings['columns'] as $columnIndex=>$cntrArr){
            if (!isset($cntrArr['Filter'])){$settings['columns'][$columnIndex]['Filter']='';}
            if ($resetFilter){$cntrArr['Filter']='';}
            $column=explode($S,$cntrArr['Column']);
            $column=array_shift($column);
            if (!empty($cntrArr['Filter'])){$selector[$column]='%'.$cntrArr['Filter'].'%';}
        }
        return $selector;        
    }

    /**
    * Comments can be added by users with COMMENT_PRIVILEGES and Read access to the entry. Write access is not required.
    */
    private function commentPermitted(array $entry):bool
    {
        if (empty($entry['Source']) || empty($entry['EntryId'])){
            return FALSE;
        }
        if (!$this->oc['SourcePot\Datapool\Foundation\Access']->hasRights([],self::COMMENT_PRIVILEGES)){
            return FALSE;
        }
        return !empty($this->oc['SourcePot\Datapool\Foundation\Access']->access($entry,'Read'));
    }

    public function comments(array $arr):array
    {
        $arr['html']=(isset($arr['html']))?$arr['html']:'';
        if (empty($arr['selector'])){return $arr;}
        $targetId=(isset($arr['containerId']))?$arr['containerId']:$arr['callingFunction'];
        $arr['class']=(isset($arr['class']))?$arr['class']:'comment';
        $arr['style']=(isset($arr['style']))?$arr['style']:[];
        // process form
        $formData=$this->oc['SourcePot\Datapool\Foundation\Element']->formProcessing($arr['callingClass'],$targetId);
        if (isset($formData['cmd']['Add comment'])){
            if (empty($formData['val']['comment'])){
                $this->oc['logger']->log('warning','Adding comment failed: comment was empty',$formData['val']);         
            } else {
                $source=key($formData['cmd']['Add comment']);
                $entryId=key($formData['cmd']['Add comment'][$source]);
                // Re-read the entry with the current user's Read rights. Only the new comment is added to the
                // fresh entry, so the rest of the entry is never overwritten by a stale or read-only copy.
                $entry=$this->oc['SourcePot\Datapool\Foundation\Database']->entryById(['Source'=>$source,'EntryId'=>$entryId],FALSE,'Read');
                if ($this->commentPermitted($entry)){
                    // The comment's key is its creation time. Two comments within the same second get consecutive keys instead of overwriting each other.
                    $timeStamp=time();
                    while (isset($entry['Content']['Comments'][$timeStamp])){
                        $timeStamp++;
                    }
                    $entry['Content']['Comments'][$timeStamp]=['Comment'=>$formData['val']['comment'],'Author'=>$this->oc['SourcePot\Datapool\Root']->getCurrentUserEntryId()];
                    // System call: Read access plus COMMENT_PRIVILEGES are sufficient to add a comment, Write access is not required
                    $entry=$this->oc['SourcePot\Datapool\Foundation\Database']->updateEntry($entry,TRUE);
                    $arr['selector']['Content']['Comments']=$entry['Content']['Comments']??[];
                    $formData['val']['comment']='';
                } else {
                    $this->oc['logger']->log('warning','Adding comment failed: no read access or insufficient privileges',['Source'=>$source,'EntryId'=>$entryId]);
                }
            }
        }
        // show comments
        if (isset($arr['selector']['Content']['Comments'])){
            $Comments=$arr['selector']['Content']['Comments'];
        } else {
            $Comments=[];
        }
        $commentsHtml='';
        foreach($Comments as $creationTimestamp=>$comment){
            $footer=$this->oc['SourcePot\Datapool\Tools\MiscTools']->getDateTime('@'.$creationTimestamp);
            $footer.=' '.$this->oc['SourcePot\Datapool\Foundation\User']->userAbstract($comment['Author'],3);
            $commentHtml=$this->oc['SourcePot\Datapool\Foundation\Element']->element(['tag'=>'p','element-content'=>$comment['Comment'],'keep-element-content'=>FALSE,'class'=>$arr['class']]);
            $commentHtml=preg_replace("/([\x{1f000}-\x{1ffff}])/u",' <span class="emoji">${1}</span> ',$commentHtml);
            $commentHtml.=$this->oc['SourcePot\Datapool\Foundation\Element']->element(['tag'=>'p','element-content'=>$footer,'keep-element-content'=>FALSE,'class'=>$arr['class'].'-footer']);
            $commentsHtml.=$this->oc['SourcePot\Datapool\Foundation\Element']->element(['tag'=>'div','element-content'=>$commentHtml,'keep-element-content'=>TRUE,'class'=>$arr['class']]);
        }
        // new comment
        $textId=$targetId.'-text';
        $newComment='';
        if (isset($arr['selector']['Read'])){
            if ($this->commentPermitted($arr['selector'])){
                $newComment.=$this->oc['SourcePot\Datapool\Foundation\Element']->element(['tag'=>'h3','element-content'=>'New comment','style'=>['float'=>'left','clear'=>'both','margin'=>'0 5px']]);
                $newComment.=$this->oc['SourcePot\Datapool\Foundation\Element']->element(['tag'=>'textarea','element-content'=>$formData['val']['comment']??'','placeholder'=>'e.g. My new comment','key'=>['comment'],'id'=>$textId,'style'=>['float'=>'left','clear'=>'both','width'=>'95%','font-size'=>'1.2rem'],'callingClass'=>$arr['callingClass'],'callingFunction'=>$targetId,'excontainer'=>TRUE]);
                $newComment.=$this->oc['SourcePot\Datapool\Foundation\Container']->container('Emojis for '.$textId,'generic',$arr['selector'],['method'=>'emojis','classWithNamespace'=>'SourcePot\Datapool\Tools\HTMLbuilder','target'=>$textId]);
                $newComment.=$this->oc['SourcePot\Datapool\Foundation\Element']->element(['tag'=>'button','element-content'=>'Add','key'=>['Add comment',$arr['selector']['Source'],$arr['selector']['EntryId']],'style'=>['float'=>'left','clear'=>'both','margin'=>'5px'],'callingClass'=>$arr['callingClass'],'callingFunction'=>$targetId,]);
                $appArr=['html'=>$newComment,'icon'=>'&#9871;','title'=>'Add comment','style'=>['clear'=>'both'],'open'=>!empty($formData['val']['comment'])];
                $newComment=$this->oc['SourcePot\Datapool\Tools\HTMLbuilder']->app($appArr);
            }
        }
        $arr['html'].=$commentsHtml.$newComment;
        return $arr;
    }
    
    public function sendEntry(array $arr):array
    {
        if (!isset($arr['html'])){$arr['html']='';}
        // init settings
        $availableTransmitter=$this->oc['SourcePot\Datapool\Root']->getImplementedInterfaces('SourcePot\Datapool\Interfaces\Transmitter');
        $arr['settings']['Transmitter']=(isset($arr['settings']['Transmitter']))?$arr['settings']['Transmitter']:current($availableTransmitter);
        $arr['settings']['relevantFlatUserContentKey']=$this->oc[$arr['settings']['Transmitter']]->getRelevantFlatUserContentKey();
        // get entry
        $arr['selector']=$this->oc['SourcePot\Datapool\Foundation\Database']->entryById($arr['selector']);
        // process form
        $formData=$this->oc['SourcePot\Datapool\Foundation\Element']->formProcessing($arr['callingClass'],$arr['callingFunction']);
        if (!empty($formData['cmd'])){
            $arr['settings']=array_merge($arr['settings'],$formData['val']['settings']);
            $arr['settings']['relevantFlatUserContentKey']=$this->oc[$arr['settings']['Transmitter']]->getRelevantFlatUserContentKey();
            $arr['selector']['Content']=array_merge($arr['selector']['Content'],$formData['val']['selector']['Content']);
            if (isset($formData['cmd']['send'])){
                $this->oc[$arr['settings']['Transmitter']]->send($arr['settings']['Recipient'],$arr['selector']);
            }
        }
        $arr['settings']['Recipient']=$arr['settings']['Recipient']??($this->oc['SourcePot\Datapool\Root']->getCurrentUserEntryId());
        // create form
        $matrix=[];
        $selectArr=['callingClass'=>$arr['callingClass'],'callingFunction'=>$arr['callingFunction'],'excontainer'=>FALSE];
        $selectArr['options']=$availableTransmitter;
        $selectArr['key']=['settings','Transmitter'];
        $selectArr['selected']=$arr['settings']['Transmitter'];
        $matrix['Transmitter']['Value']=$this->oc['SourcePot\Datapool\Tools\HTMLbuilder']->select($selectArr);
        $selectArr['options']=$this->oc['SourcePot\Datapool\Foundation\User']->getUserOptions([],$arr['settings']['relevantFlatUserContentKey']);
        $selectArr['key']=['settings','Recipient'];
        $selectArr['selected']=$arr['settings']['Recipient'];
        $matrix['Recipient']['Value']=$this->oc['SourcePot\Datapool\Tools\HTMLbuilder']->select($selectArr);
        $selectArr['excontainer']=TRUE;
        $selectArr['tag']='input';
        $selectArr['type']='text';
        //$selectArr['value']=(isset($arr['selector']['Content']['Subject']))?$arr['selector']['Content']['Subject']:((isset($arr['selector']['Name']))?$arr['selector']['Name']:'...');
        $selectArr['value']=$selectArr['value']??$arr['selector']['Content']['Subject']??$arr['selector']['Name']??'...';
        $selectArr['key']=['selector','Content','Subject'];
        $matrix['Subject']['Value']=$this->oc['SourcePot\Datapool\Foundation\Element']->element($selectArr);
        $selectArr['excontainer']=FALSE;
        $selectArr['type']='submit';
        $selectArr['value']='Send';
        $selectArr['hasCover']=TRUE;
        $selectArr['key']=['send'];
        $matrix['']['Value']=$this->oc['SourcePot\Datapool\Foundation\Element']->element($selectArr);
        $arr['html'].=$this->oc['SourcePot\Datapool\Tools\HTMLbuilder']->table(['matrix'=>$matrix,'hideHeader'=>TRUE,'hideKeys'=>FALSE,'keep-element-content'=>TRUE]);
        return $arr;
    }    

    public function getImageShuffle(array $arr):array
    {
        $arr['html']='';
        foreach($this->oc['SourcePot\Datapool\Foundation\Database']->entryIterator($arr['selector'],FALSE,'Read',$arr['settings']['orderBy']??'Date',$arr['settings']['isAsc']??FALSE,$arr['settings']['limit']??4,) as $entry){
            $style=self::IMAGE_SHUFFLE_TILE_STYLE;
            $style['z-index']=(empty($arr['html']))?10:5;
            $arr['html'].=$this->oc['SourcePot\Datapool\Foundation\Element']->element(['tag'=>'div','element-content'=>'Loading...','keep-element-content'=>TRUE,'function'=>'loadEntry','source'=>$entry['Source'],'entry-id'=>$entry['EntryId'],'class'=>'multimedia','style'=>$style]);
        }
        $arr['html']=$this->oc['SourcePot\Datapool\Foundation\Element']->element(['tag'=>'div','element-content'=>$arr['html'],'keep-element-content'=>TRUE,'class'=>'mediashuffle','style'=>['position'=>'relative','width'=>self::IMAGE_SHUFFLE_TILE_STYLE['width'],'height'=>self::IMAGE_SHUFFLE_TILE_STYLE['height']+50]]);
        return $arr;
    }
    
}
?>
