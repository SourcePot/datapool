<?php
/*
* This file is part of the Datapool CMS package.
* @package Datapool
* @author Carsten Wallenhauer <admin@datapool.info>
* @copyright 2023 to today Carsten Wallenhauer
* @license https://www.gnu.org/licenses/agpl-3.0.html AGPL-v3
*/
declare(strict_types=1);

namespace SourcePot\Datapool\Tools;

class MediaTools{

    private $oc=[];

    private const ICON_DEFAULT_SIZE=70;
    private const TMP_FILE_PERMISSIONS=0774;
    private const MD_STYLECLASS_TAGS=['h1','h2','h3','code','ul','ol','li','b','i','p'];

    // html allowed in Markdown documents: tag => tag specific attributes, everything else is removed
    private const MD_ALLOWED_TAGS=[
        'h1'=>[],'h2'=>[],'h3'=>[],'h4'=>[],'h5'=>[],'h6'=>[],'p'=>[],'br'=>[],'hr'=>[],'div'=>[],'span'=>[],'blockquote'=>[],'pre'=>[],'code'=>[],
        'b'=>[],'strong'=>[],'i'=>[],'em'=>[],'u'=>[],'s'=>[],'del'=>[],'ins'=>[],'mark'=>[],'small'=>[],'sub'=>[],'sup'=>[],'kbd'=>[],'abbr'=>[],'cite'=>[],'q'=>[],'center'=>[],
        'ul'=>[],'ol'=>['start','type'],'li'=>['value'],'dl'=>[],'dt'=>[],'dd'=>[],'details'=>['open'],'summary'=>[],
        'table'=>['border','cellpadding','cellspacing'],'caption'=>[],'thead'=>[],'tbody'=>[],'tfoot'=>[],'tr'=>[],'th'=>['colspan','rowspan','scope'],'td'=>['colspan','rowspan'],
        'section'=>[],'article'=>[],'header'=>[],'footer'=>[],'figure'=>[],'figcaption'=>[],
        'a'=>['href','target','download'],'img'=>['src','alt','loading'],
        'video'=>['src','poster','controls','loop','muted','autoplay','playsinline','preload'],'audio'=>['src','controls','loop','muted','preload'],'source'=>['src','type'],
        'object'=>['data','type'],'iframe'=>['src','allowfullscreen','loading'],
    ];
    private const MD_ALLOWED_ATTRIBUTES=['id','class','title','style','lang','dir','align','valign','width','height'];
    private const MD_VOID_TAGS=['br','hr','img','source'];
    // these tags are removed including their content, the content of all other tags which are not allowed is kept
    private const MD_REMOVE_WITH_CONTENT=['script','style','template','noscript','svg','math','textarea','select','title','xmp','noembed','noframes','plaintext','embed','applet'];
    // style classes set by ExifTools::addOrientation() and the EXIF orientation they stand for
    private const STYLE_CLASS_ORIENTATION=['rotate0'=>1,'rotate0 flippedY'=>2,'rotate180'=>3,'rotate180 flippedY'=>4,'rotate90 flippedX'=>5,'rotate90'=>6,'rotate270 flippedX'=>7,'rotate270'=>8];
    
    public function __construct(array $oc)
    {
        $this->oc=$oc;
    }

    Public function loadOc(array $oc):void
    {
        $this->oc=$oc;
    }

    public function getPreview(array $arr):array
    {
        $arr['html']=$arr['html']??'';
        if (empty($arr['selector']['Source']) || empty($arr['selector']['EntryId'])){
            return $arr;
        }
        $arr=$this->addTmpFile($arr);
        // style property adjustments
        $arr['maxDim']=$arr['maxDim']??$arr['settings']['maxDim']??NULL;
        $arr['minDim']=$arr['minDim']??$arr['settings']['minDim']??NULL;
        if (!empty($arr['maxDim'])){
            $arr['settings']['style']['max-width']=$arr['settings']['style']['max-height']=$arr['maxDim'];
        }
        if (!empty($arr['wrapperSettings']['style'])){
            $styleArr=(is_array($arr['wrapperSettings']['style']))?$arr['wrapperSettings']['style']:$this->oc['SourcePot\Datapool\Tools\MiscTools']->style2arr($arr['wrapperSettings']['style']);
            if (isset($styleArr['max-width'])){
                $arr['settings']['style']['max-width']=intval(trim($styleArr['max-width'],'px%'))-10;
            }
            if (isset($styleArr['max-height'])){
                $arr['settings']['style']['max-height']=intval(trim($styleArr['max-height'],'px%'))-40;
            }
        }
        $isSmallPreview=(!empty($arr['settings']['style']['max-width']) || !empty($arr['settings']['style']['max-height']));
        // create preview based on 'MIME-Type'
        if (!isset($arr['selector']['Params']['TmpFile']['MIME-Type'])){
            $arr['html']='';
        } else if (mb_strpos($arr['selector']['Params']['TmpFile']['MIME-Type'],'image')===0 && (!empty($arr['selector']['Params']['GPano']) && empty($arr['containerId']))){
            $arr=$this->getPhotoShere($arr);
        } else if (mb_strpos($arr['selector']['Params']['TmpFile']['MIME-Type'],'image')===0){
            $imageHtml=$this->getImage($arr);
            // add wrapper div
            $wrapperStyleTemplate=['overflow'=>'hidden','cursor'=>'pointer'];
            $imageArr=['tag'=>'div','element-content'=>$imageHtml,'keep-element-content'=>TRUE,'title'=>$arr['selector']['Name'],'class'=>'preview','source'=>$arr['selector']['Source'],'entry-id'=>$arr['selector']['EntryId']];
            $imageArr['id']='img-'.md5($arr['selector']['EntryId']);
            if (isset($arr['containerId'])){$imageArr['id'].='-'.$arr['containerId'];}
            $imageArr['style']=array_merge($wrapperStyleTemplate,$arr['wrapper']['style']??[]);
            $arr['html'].=$this->oc['SourcePot\Datapool\Foundation\Element']->element($imageArr);
        } else if (mb_strpos($arr['selector']['Params']['TmpFile']['MIME-Type'],'application/json')===0){
            $json=$this->oc['SourcePot\Datapool\Root']->file_get_contents_utf8($arr['selector']['Params']['TmpFile']['Source']);
            $json=json_decode($json,TRUE,512,JSON_INVALID_UTF8_IGNORE);
            $matrix=$this->oc['SourcePot\Datapool\Tools\MiscTools']->arr2matrix($json,\SourcePot\Datapool\Root::ONEDIMSEPARATOR,$isSmallPreview);
            $arr['html'].=$this->oc['SourcePot\Datapool\Tools\HTMLbuilder']->table(['matrix'=>$matrix,'hideHeader'=>TRUE,'hideKeys'=>TRUE,'caption'=>$arr['selector']['Name'],'keep-element-content'=>TRUE,'style'=>['clear'=>'both'],'class'=>'matrix']);
        } else if (!empty($arr['selector']['Params']['Email']) && $this->isHtmlFile($arr['selector'])){
            // html of a received email: present the html (the spreadsheet reader would detect it as a table)
            $arr=$this->getSandboxedHtml($arr);
        } else if (isset($arr['selector']['Params']['File']['SpreadsheetIteratorClass'])){
            $arr=$this->getSpreadsheet($arr,$isSmallPreview);
        } else if (mb_strpos($arr['selector']['Params']['TmpFile']['MIME-Type'],'application/zip')===0){
            $arr=$this->getArchive($arr,$isSmallPreview);
        } else if (mb_strpos($arr['selector']['Params']['TmpFile']['MIME-Type'],'text/')===0 && $arr['selector']['Params']['TmpFile']['Extension']==='md'){
            $arr=$this->getMarkdown($arr);
        } else if ((mb_strpos($arr['selector']['Params']['TmpFile']['MIME-Type'],'audio/')===0 || mb_strpos($arr['selector']['Params']['TmpFile']['MIME-Type'],'video/')===0) && empty($arr['selector']['Params']['Email'])){
            $arr=$this->getVideoAudio($arr);
        } else {
            $arr=$this->getObj($arr);
        }
        return $arr;
    }

    public function getIcon(array $arr):array|string
    {
        $arr['html']=$arr['html']??'';
        $arr['maxDim']=$arr['maxDim']??self::ICON_DEFAULT_SIZE;
        $arr['margin']=$arr['margin']??'5px';
        $arr['selector']['Params']['TmpFile']['MIME-Type']=$arr['selector']['Params']['TmpFile']['MIME-Type']??'text';
        $fontSize=round(intval($arr['maxDim'])*0.25);
        $arr=$this->addTmpFile($arr);
        // get text
        $text=empty($arr['selector']['Name'])?'?':mb_substr($arr['selector']['Name'],0,7);
        // add content: text, image
        if (mb_strpos($arr['selector']['Params']['TmpFile']['MIME-Type'],'image')===0){
            $arr['returnImgFileOnly']=TRUE;
            $imgArr=$arr;
            $imgArr['maxDim']=$arr['maxDim']*4;
            $iconSrc=$this->getImage($imgArr);
        } else {
            $iconArr=['tag'=>'p','element-content'=>$text,'keep-element-content'=>FALSE,'class'=>'icon','style'=>['font-size'=>$fontSize,'width'=>$arr['maxDim'],'line-height'=>$arr['maxDim']]];
            $iconHtml=$this->oc['SourcePot\Datapool\Foundation\Element']->element($iconArr);
        }
        // add wrapper div
        $style=['width'=>$arr['maxDim'],'height'=>$arr['maxDim'],'margin'=>$arr['margin']];
        $imageArr=['tag'=>'div','element-content'=>'<br/>','keep-element-content'=>TRUE,'class'=>'icon','style'=>$style];
        $imageArr['title']=$text;
        if (isset($iconHtml)){
            $imageArr['element-content']=$iconHtml;
        }
        if (isset($iconSrc)){
            $imageArr['style']['background-image']='url('.$iconSrc.')';
        }
        $arr['html'].=$this->oc['SourcePot\Datapool\Foundation\Element']->element($imageArr);
        if (empty($arr['returnHtmlOnly'])){
            return $arr;
        } else {
            return $arr['html'];
        }
    }
    
    public function presentEntry(array $arr):array|string{
        if (empty($arr['selector'])){
            return $this->oc['SourcePot\Datapool\Foundation\Element']->element(['tag'=>'p','element-content'=>__FUNCTION__.' called arr["selector"] being empty.']);
        } else if (!isset($arr['selector']['Content'])){
            return $this->oc['SourcePot\Datapool\Foundation\Element']->element(['tag'=>'p','element-content'=>__FUNCTION__.' called, but arr["selector*]["Content"] is missing.']);    
        } else if (empty($arr['setting'])){
            return $this->oc['SourcePot\Datapool\Foundation\Element']->element(['tag'=>'p','element-content'=>__FUNCTION__.' called with arr["setting"] being empty.']);
        }
        if (!isset($arr['html'])){$arr['html']='';}
        // compile entry and add presentation keys
        if (!empty($arr['setting']['Show userAbstract'])){$arr['selector'][':::userAbstract']=TRUE;}
        if (!empty($arr['setting']['Show getPreview'])){$arr['selector'][':::getPreview']=TRUE;}
        $arrElements=['arr'=>$arr,'elements'=>[]];
        // settings entries are not presented
        $flatEntry=(mb_strpos($arr['selector']['Source']??'','settings')===0)?[]:$this->oc['SourcePot\Datapool\Tools\MiscTools']->arr2flat($arr['selector']);
        foreach($flatEntry as $flatEntryKey=>$flatEntryValue){
            $flatEntryKey=str_replace(\SourcePot\Datapool\Root::ONEDIMSEPARATOR,'|',$flatEntryKey);
            $arrElements=$this->addElementFromKeySettingValue($arrElements,$flatEntryKey,$flatEntryValue);
        }
        // sort html elements and prsent them in order
        $arr=$arrElements['arr'];
        ksort($arrElements['elements']);
        foreach($arrElements['elements'] as $presentationIndex=>$element){
            if (!empty($element['element'])){
                $arr['html'].=$this->oc['SourcePot\Datapool\Foundation\Element']->element($element['element']);
            }
            if (isset($element['html'])){
                $arr['html'].=$element['html'];    
            }
        }
        if (!empty($arr['setting']['Show entry editor'])){$arr=$this->oc['SourcePot\Datapool\Foundation\Container']->entryEditor($arr);}
        if (empty($arr['returnHtmlOnly'])){
            return $arr;
        } else {
            return $arr['html'];
        }
    }
    
    private function addElementFromKeySettingValue(array $arrElements,$key,$value):array
    {
        // comments are excluded due to varying keys
        if (mb_strpos($key,'Content|Comments')===0){return $arrElements;}
        // if setting key does not exist yet add the standard key-value
        if (!isset($arrElements['arr']['setting']['Key tags'][$key])){
            $arrElements['arr']['settingNeedsUpdate']=TRUE;
            
            $presentationIndex=1;
            while(isset($arrElements['elements'][$presentationIndex])){$presentationIndex+=10;}
            $arrElements['arr']['setting']['Key tags'][$key]=['presentation-index'=>$presentationIndex];
            
            $class=$arrElements['arr']['selector']['Source'];
            if (mb_strpos($key,':::')===0){
                $arrElements['arr']['setting']['Key tags'][$key]['class']=$class;
            } else {
                $style=['float'=>'left','clear'=>'both','font-size'=>'1em','padding'=>'0.5em','display'=>'initial'];
                if (strcmp($key,'Name')!==0 && strcmp($key,'Message')!==0 && strcmp($key,'Date')!==0){$style['display']='none';}
                $arrElements['arr']['setting']['Key tags'][$key]['element']=['tag'=>'p','style'=>$style,'class'=>$class,'keep-element-content'=>''];
            }
        }
        // create elements or widgets for presentation on the web page
        $presentationIndex=$arrElements['arr']['setting']['Key tags'][$key]['presentation-index'];
        $arrElements['elements'][$presentationIndex]=$arrElements['arr']['setting']['Key tags'][$key];
        $arrElements['elements'][$presentationIndex]['entryKey']=$key;
        if (mb_strpos($key,':::')===0){
            $widgetArr=$arrElements['arr'];
            if (strcmp($key,':::userAbstract')===0){
                $widgetArr['wrapResult']=['tag'=>'div','style'=>['float'=>'left','clear'=>'both','width'=>'100%','color'=>'#000','background-color'=>'#fff8']];
                $widgetArr['selector']=['Source'=>$this->oc['SourcePot\Datapool\Foundation\User']->getEntryTable(),'EntryId'=>$arrElements['arr']['selector']['Owner']];
                $arrElements['elements'][$presentationIndex]['html']=$this->oc['SourcePot\Datapool\Foundation\User']->userAbstract($widgetArr,2);
            } else if (strcmp($key,':::getPreview')===0){
                $widgetArr['returnHtmlOnly']=TRUE;
                $widgetArr=array_merge($widgetArr,$arrElements['arr']['setting']['Key tags'][$key]);
                $arrElements['elements'][$presentationIndex]['html']=$this->getPreview($widgetArr);
            }
        } else {
            $arrElements['elements'][$presentationIndex]['element']['element-content']=strval($value);
        }
        return $arrElements;
    }
    
    public function loadImage(array $arr):array|bool
    {
        $arr['selector']=$this->oc['SourcePot\Datapool\Foundation\Database']->entryById($arr['selector']);
        $arr=$this->addTmpFile($arr);
        // get source file
        if (is_file($arr['selector']['Params']['TmpFile']['Source']??'')){
            // get target file
            $arr['src']=$this->oc['SourcePot\Datapool\Foundation\Filespace']->abs2rel($arr['selector']['Params']['TmpFile']['Source']);
            $arr['title']='';
            if (!empty($arr['selector']['Params']['Address']['display_name'])){$arr['title']=$arr['selector']['Params']['Address']['display_name'];}
            if (!empty($arr['selector']['Params']['Geo']['alt'])){$arr['title'].=' | Altitude: '.$arr['selector']['Params']['Geo']['alt'];}
            $arr['title']=htmlentities($arr['title']);
            if (isset($arr['selector']['Params']['TmpFile']['Style class'])){
                $arr['class']=$arr['selector']['Params']['TmpFile']['Style class'];
            } else {
                $arr['class']='';
            }
            return $arr;
        } else {
            return FALSE;
        }
    }
    
    private function getArchive(array $arr,bool $isSmallPreview=FALSE):array
    {
        $arr['settings']['style']=$arr['settings']['style']??[];
        $arr['settings']['style']=array_merge(['overflow'=>'hidden'],$arr['settings']['style']);
        $matrix=[];
        $zip=new \ZipArchive;
        if ($zip->open($arr['selector']['Params']['TmpFile']['Source'])===TRUE){
            $zipFileCount=$zip->numFiles;
            for( $i=0;$i<$zip->numFiles;$i++){ 
                $stat=$zip->statIndex($i);
                if (!$isSmallPreview || $i<3){
                    $matrix[$i+1]=['File'=>basename($stat['name'])];
                } else if ($i>=4){
                    $matrix['']=['File'=>'...'];
                    break;
                }
            }
            $zip->close();
        }
        $caption=$arr['selector']['Name'].' ('.($zipFileCount??0).' files)';
        $archivePreview=$this->oc['SourcePot\Datapool\Tools\HTMLbuilder']->table(['matrix'=>$matrix,'hideHeader'=>False,'hideKeys'=>FALSE,'caption'=>$caption,'keep-element-content'=>TRUE,'style'=>['clear'=>'both','font-size'=>($isSmallPreview?'0.6rem':'1rem')]]);
        $arr['html']=$this->oc['SourcePot\Datapool\Foundation\Element']->element(['tag'=>'div','element-content'=>$archivePreview,'keep-element-content'=>TRUE,'style'=>$arr['settings']['style']]);
        return $arr;
    }

    private function getSpreadsheet(array $arr,bool $isSmallPreview=FALSE):array
    {
        $arr['settings']['style']=$arr['settings']['style']??[];
        $arr['settings']['style']=array_merge(['overflow'=>'auto'],$arr['settings']['style']);
        [$iteratorClass,$iteratorMethod]=$this->oc['SourcePot\Datapool\Tools\XLStools']->getIteratorClassMethod($arr['selector']);
        $worksheetNames=array_keys($arr['selector']['Params']['File']['SpreadsheetByWorksheet']??[0=>[]]);
        $spreadsheetsHtml='';
        foreach($worksheetNames as $worksheetName){
            $matrixIndex=0;
            $matrixces=$matrixRowCount=[];
            $lastKeys=[];
            foreach($this->oc[$iteratorClass]->$iteratorMethod($arr['selector'],$worksheetName,$isSmallPreview?10:-1) as $key=>$data){
                if ($lastKeys!==array_keys($data)){
                    $matrixIndex++;
                }
                $matrixces[$matrixIndex][$key]=$data;
                $matrixRowCount[$matrixIndex]=$matrixRowCount[$matrixIndex]??0;
                $matrixRowCount[$matrixIndex]++;
                $lastKeys=array_keys($data);
            }
            foreach($matrixces as $matrixIndex=>$matrix){
                $caption=$arr['selector']['Name'].' "'.$worksheetName.'" ('.$matrixIndex.':'.$matrixRowCount[$matrixIndex].' rows)';
                $spreadsheetsHtml.=$this->oc['SourcePot\Datapool\Tools\HTMLbuilder']->table(['matrix'=>$matrix,'hideHeader'=>FALSE,'hideKeys'=>FALSE,'keep-element-content'=>FALSE,'caption'=>$caption,'style'=>['clear'=>'both','font-size'=>($isSmallPreview?'0.6rem':'1rem')]]);
            }
        }
        $arr['html']=$this->oc['SourcePot\Datapool\Foundation\Element']->element(['tag'=>'div','element-content'=>$spreadsheetsHtml,'keep-element-content'=>TRUE,'style'=>$arr['settings']['style']]);
        return $arr;
    }

    private function getMarkdown(array $arr):array
    {
        $arr['settings']['style']=$arr['settings']['style']??[];
        $arr['settings']['style']=array_merge(['overflow'=>'hidden'],$arr['settings']['style']);
        // process form
        $btnArr=['selector'=>$arr['selector'],'callingClass'=>$arr['callingClass']??__CLASS__,'callingFunction'=>md5(__FUNCTION__.$arr['selector']['Source'].$arr['selector']['EntryId'])];
        $formData=$this->oc['SourcePot\Datapool\Foundation\Element']->formProcessing($btnArr['callingClass'],$btnArr['callingFunction']);
        if (isset($formData['val']['content'])){
            $source=key($formData['val']['content']);
            $entryId=key($formData['val']['content'][$source]);
            $mdSelector=['Source'=>$source,'EntryId'=>$entryId];
            $mdEntry=$this->oc['SourcePot\Datapool\Foundation\Database']->entryById($mdSelector,TRUE);
            if ($mdEntry && $this->oc['SourcePot\Datapool\Foundation\Access']->access($mdEntry,'Write')){
                $mdFile=$this->oc['SourcePot\Datapool\Foundation\Filespace']->selector2file($mdSelector);
                $md=$formData['val']['content'][$source][$entryId];
                file_put_contents($mdFile,$md);
            } else {
                $this->oc['logger']->log('warning','No write access to entry "{EntryId}", the Markdown text was not saved',$mdSelector);
                $md=file_get_contents($arr['selector']['Params']['TmpFile']['Source']);
            }
        } else {
            $md=file_get_contents($arr['selector']['Params']['TmpFile']['Source']);
        }
        $md=$md?:'Markdown content missing...';
        if ($this->oc['SourcePot\Datapool\Tools\NetworkTools']->getEditMode($arr['selector'])){
            $contentArr=['tag'=>'textarea','element-content'=>$md,'keep-element-content'=>TRUE,'callingClass'=>$btnArr['callingClass'],'callingFunction'=>$btnArr['callingFunction'],'excontainer'=>TRUE];
            $contentArr['key']=['content',$arr['selector']['Source'],$arr['selector']['EntryId']];
            $contentArr['style']=['text-align'=>'left','width'=>'98%','height'=>'50vh'];
            $contentArr['class']='code';
            $contentHtml=$this->oc['SourcePot\Datapool\Foundation\Element']->element($contentArr);
            $btnArr['cmd']='show';
        } else {
            $contentHtml=\Michelf\Markdown::defaultTransform($md);
            $contentHtml=$this->sanitizeHtml($contentHtml);
            $contentHtml=$this->oc['SourcePot\Datapool\Foundation\Element']->addclass2simpleTags($contentHtml,self::MD_STYLECLASS_TAGS,'md');
            $btnArr['cmd']='edit';
        }
        $arr['html'].=$this->oc['SourcePot\Datapool\Tools\HTMLbuilder']->btn($btnArr);
        $arr['html'].=$this->oc['SourcePot\Datapool\Foundation\Element']->element(['tag'=>'div','element-content'=>$contentHtml,'keep-element-content'=>TRUE,'style'=>$arr['settings']['style']]);
        return $arr;
    }

    /**
    * Rebuilds html from allowed tags and attributes only, i.e. scripts, event handlers, forms etc. are removed.
    * Media tags don't need a nonce, the nonce is relevant for scripts and style elements only.
    */
    private function sanitizeHtml(string $html):string
    {
        $html='<!DOCTYPE html><html><head><meta charset="UTF-8"></head><body>'.$html.'</body></html>';
        if (class_exists('\Dom\HTMLDocument')){
            // PHP >=8.4, html5 parser
            $doc=\Dom\HTMLDocument::createFromString($html,LIBXML_NOERROR,'UTF-8');
        } else {
            $doc=new \DOMDocument();
            $doc->loadHTML($html,LIBXML_NOERROR|LIBXML_NOWARNING);
        }
        $body=$doc->getElementsByTagName('body')->item(0);
        return ($body===NULL)?'':$this->sanitizeChildNodes($body);
    }

    private function sanitizeChildNodes($parent):string
    {
        $html='';
        foreach($parent->childNodes as $node){
            if ($node->nodeType===XML_TEXT_NODE || $node->nodeType===XML_CDATA_SECTION_NODE){
                $html.=htmlspecialchars($node->nodeValue,ENT_NOQUOTES|ENT_SUBSTITUTE,'UTF-8');
            }
            if ($node->nodeType!==XML_ELEMENT_NODE){continue;}
            $tag=strtolower($node->localName);
            if (in_array($tag,self::MD_REMOVE_WITH_CONTENT,TRUE)){continue;}
            $content=$this->sanitizeChildNodes($node);
            $attributes=isset(self::MD_ALLOWED_TAGS[$tag])?$this->sanitizeAttributes($node,$tag):NULL;
            if ($attributes===NULL){
                $html.=$content;
            } else {
                $html.='<'.$tag.$attributes.'>'.(in_array($tag,self::MD_VOID_TAGS,TRUE)?'':($content.'</'.$tag.'>'));
            }
        }
        return $html;
    }

    /**
    * @return string|null Html-string of the allowed attributes or NULL if the tag must not be used
    */
    private function sanitizeAttributes($node,string $tag):?string
    {
        $attributes=[];
        foreach($node->attributes as $attribute){
            $name=strtolower($attribute->nodeName);
            $value=$attribute->nodeValue;
            if (!in_array($name,self::MD_ALLOWED_ATTRIBUTES,TRUE) && !in_array($name,self::MD_ALLOWED_TAGS[$tag],TRUE)){continue;}
            if (in_array($name,['href','src','poster','data'],TRUE)){
                $value=$this->sanitizeUrl($value,$tag);
            } else if ($name==='style'){
                $value=$this->sanitizeStyle($value);
            } else if ($name==='id'){
                // the prefix prevents conflicts with ids used by the web app
                $value='md-'.$value;
            }
            if ($value!==NULL){$attributes[$name]=$value;}
        }
        if ($tag==='iframe'){
            if (empty($attributes['src'])){return NULL;}
            $attributes['sandbox']='allow-scripts allow-same-origin allow-popups';
        } else if ($tag==='object'){
            if (empty($attributes['data'])){return NULL;}
            $attributes['type']='application/pdf';
        } else if ($tag==='a' && isset($attributes['target'])){
            $attributes['rel']='noopener noreferrer';
        }
        $html='';
        foreach($attributes as $name=>$value){
            $html.=' '.$name.'="'.htmlspecialchars($value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8').'"';
        }
        return $html;
    }

    private function sanitizeUrl(string $url,string $tag):?string
    {
        // browsers ignore control characters and treat a backslash like a slash
        $url=str_replace('\\','/',trim(preg_replace('/[\x00-\x1F\x7F]/','',$url)));
        $scheme=preg_match('/^([^\/?#]*?):/',$url,$match)?strtolower(trim($match[1])):'';
        $isLocal=($scheme==='' && strpos($url,'//')!==0);
        if ($tag==='iframe'){
            // only sources which are allowed by the Content-Security-Policy
            foreach(\SourcePot\Datapool\Foundation\Backbone::CSP_SOURCES['frame-src']??[] as $source){
                if (strpos($url,rtrim($source,'/').'/')===0){return $url;}
            }
            return NULL;
        } else if ($tag==='object'){
            return ($isLocal && preg_match('/^[^?#]+\.pdf([?#].*)?$/i',$url))?$url:NULL;
        } else if ($tag==='a'){
            if (strpos($url,'#')===0 && strlen($url)>1){return '#md-'.substr($url,1);}
            return in_array($scheme,['','http','https','mailto','tel'],TRUE)?$url:NULL;
        } else if ($tag==='img' && preg_match('/^data:image\/(png|jpe?g|gif|webp);base64,[a-z0-9+\/=\s]+$/i',$url)){
            return $url;
        }
        return in_array($scheme,['','http','https'],TRUE)?$url:NULL;
    }

    private function sanitizeStyle(string $style):?string
    {
        // content must not be placed on top of the web app
        $declarations=[];
        foreach(explode(';',$style) as $declaration){
            if (trim($declaration)==='' || preg_match('/\\\\|\/\*|^\s*(position|z-index)\s*:/i',$declaration)){continue;}
            $declarations[]=trim($declaration);
        }
        return empty($declarations)?NULL:implode(';',$declarations).';';
    }

    private function getVideoAudio(array $arr):array
    {
        $arr['html']='';
        $tag=(mb_strpos($arr['selector']['Params']['TmpFile']['MIME-Type'],'video')===0)?'video':'audio';
        if (is_file($arr['selector']['Params']['TmpFile']['Source'])){
            if (!empty($arr['settings']['style']['maxDim'])){
                $arr['settings']['style']['max-width']=$arr['settings']['style']['max-height']=$arr['settings']['style']['maxDim'];
                unset($arr['settings']['style']['maxDim']);
            }
            $src=$this->oc['SourcePot\Datapool\Foundation\Filespace']->abs2rel($arr['selector']['Params']['TmpFile']['Source']);
            $mediaArr=['tag'=>$tag,'src'=>$src,'type'=>$arr['selector']['Params']['File']['MIME-Type']??$arr['selector']['Params']['TmpFile']['MIME-Type'],'controls'=>TRUE,'keep-element-content'=>TRUE,'id'=>'video-'.mt_rand(1000,9999),'style'=>$arr['settings']['style']??[]];
            $mediaArr['element-content']='Cant play '.$mediaArr['type'];
            $arr['html']=$this->oc['SourcePot\Datapool\Foundation\Element']->element($mediaArr);
        } else {
            $arr['html'].=$this->tmpFileMissingHtml($arr);
        }
        return $arr;
    }

    private function tmpFileMissingHtml(array $arr):string
    {
        $fileName=$arr['selector']['Params']['File']['Name']??$arr['selector']['Params']['TmpFile']['Name']??'';
        return $this->oc['SourcePot\Datapool\Foundation\Element']->element(['tag'=>'div','element-content'=>'Sorry, file '.$fileName.' could not be copied into the presentation folder.']);
    }

    private function isHtmlFile(array $entry):bool
    {
        $extension=strtolower($entry['Params']['File']['Extension']??'');
        return $extension==='html' || $extension==='htm' || stripos($entry['Params']['File']['MIME-Type']??'','html')!==FALSE;
    }

    /**
    * Presents the html of the tmp file in a sandboxed iframe: scripts are not executed and the html has no access to the web app.
    * The page's Content-Security-Policy also applies inside the iframe, i.e. external images and <style> elements are blocked, inline styles work.
    */
    private function getSandboxedHtml(array $arr):array
    {
        $arr['html']=$arr['html']??'';
        $tmpFile=$arr['selector']['Params']['TmpFile']['Source']??'';
        if (!is_file($tmpFile)){
            $arr['html'].=$this->tmpFileMissingHtml($arr);
            return $arr;
        }
        $iframeArr=['tag'=>'iframe','element-content'=>'','sandbox'=>'','class'=>$arr['class']??'','style'=>$arr['settings']['style']??['width'=>'100%','min-height'=>'50vh','border'=>'none','background-color'=>'#fff']];
        $iframeArr['srcdoc']=$this->oc['SourcePot\Datapool\Root']->file_get_contents_utf8($tmpFile);
        $arr['html'].=$this->oc['SourcePot\Datapool\Foundation\Element']->element($iframeArr);
        return $arr;
    }

    /**
    * Presents the tmp file with an object tag. Files a browser could run scripts in (html, xml, svg, php, ...) are never served
    * from the public tmp dir with their own extension (see Filespace::safePublicExtension), html and xml are shown in a sandboxed iframe.
    */
    private function getObj(array $arr):array
    {
        $arr['html']=$arr['html']??'';
        if (is_file($arr['selector']['Params']['TmpFile']['Source'])){
            // HTML and XML files are not served with their extension (see Filespace::safePublicExtension), 
            // they are shown in a sandboxed iframe: no scripts, no access to the web app
            $mimeTypes=($arr['selector']['Params']['File']['MIME-Type']??'').' '.($arr['selector']['Params']['TmpFile']['MIME-Type']??'');
            if (($arr['selector']['Params']['TmpFile']['Extension']??'')==='bin' && preg_match('/html|xml/i',$mimeTypes)){
                return $this->getSandboxedHtml($arr);
            }
            $objArr=$arr;
            $objArr['tag']='object';
            $objArr['data']=$this->oc['SourcePot\Datapool\Foundation\Filespace']->abs2rel($arr['selector']['Params']['TmpFile']['Source']);
            $objArr['type']=$arr['selector']['Params']['File']['MIME-Type']??$arr['selector']['Params']['TmpFile']['MIME-Type'];
            $objArr['style']=$objArr['settings']['style']??[];
            $objArr['element-content']='<a href="'.$objArr['data'].'" style="float:left;clear:both;padding:2rem;" target="_blank">File <b>'.($arr['selector']['Params']['File']['Name']??'').'</b> can\'t be presented, click here to download...</a>';
            $objArr['keep-element-content']=TRUE;
            $arr['html'].=$this->oc['SourcePot\Datapool\Foundation\Element']->element($objArr);
        } else {
            $arr['html'].=$this->tmpFileMissingHtml($arr);
        }
        return $arr;
    }

    private function getPhotoShere($arr):array
    {
        $id=md5($arr['selector']['EntryId']);
        $panorama=$this->oc['SourcePot\Datapool\Foundation\Filespace']->abs2rel($arr['selector']['Params']['TmpFile']['Source']);
        $photoSpereContainerPlaceholder=['tag'=>'p','element-content'=>'Photo Sphere Placeholder...','style'=>['font-size'=>'1.4rem','width'=>'98%','text-align'=>'center']];
        $photoSpereContainerPlaceholder=$this->oc['SourcePot\Datapool\Foundation\Element']->element($photoSpereContainerPlaceholder);
        $photoSpereContainer=['tag'=>'div','class'=>'photo-sphere','id'=>$id,'element-content'=>$photoSpereContainerPlaceholder,'keep-element-content'=>TRUE,'style'=>['width'=>'98%','height'=>'70vh','max-height'=>'500px']];
        $arr['html'].=$this->oc['SourcePot\Datapool\Foundation\Element']->element($photoSpereContainer);
        $pannellumViewerScript='pannellum.viewer(\''.$id.'\',{"type":"equirectangular","panorama":"'.$panorama.'"});';
        $arr['html'].=$this->oc['SourcePot\Datapool\Foundation\Element']->element(['tag'=>'script','element-content'=>$pannellumViewerScript,'keep-element-content'=>TRUE]);
        return $arr;
    }
    
    private function getImage(array $arr):string|array
    {
        $entry=$arr['selector']??$arr;
        // return svg file without processing 
        if (stripos($entry['Params']['TmpFile']['MIME-Type'],'/svg')!==FALSE){
            return $this->oc['SourcePot\Datapool\Root']->file_get_contents_utf8($entry['Params']['TmpFile']['Source']);
        }
        // get image properties
        $tmpArr=@getimagesize($entry['Params']['TmpFile']['Source']);
        if (empty($tmpArr)){
            // is not an image
            $arr['tag']='p';
            $arr['element-content']=$entry['Params']['TmpFile']['Name'].' seems to be not an image file...';
            return $this->oc['SourcePot\Datapool\Foundation\Element']->element($arr);
        }
        // target file to be saved in the tmp directory
        $arr['targetFile']=$entry['Params']['TmpFile']['Source'];
        $arr['src']=$this->oc['SourcePot\Datapool\Foundation\Filespace']->abs2rel($arr['targetFile']);
        // is an image
        $arr['styleClass']=(empty($entry['Params']['TmpFile']['Style class']))?'rotate0':$entry['Params']['TmpFile']['Style class'];
        $arr=$this->stylestyleClass2style($arr,$entry['Params']['TmpFile']['Source']);
        $imgPropArr=[
            'sourceFile'=>$entry['Params']['TmpFile']['Source'],
            'targetFile'=>$arr['targetFile'],
            'fileType'=>$tmpArr['mime'],
            'absSinRot'=>abs(sin(deg2rad($arr['settings']['style']['deg']))),
            'scaler'=>1,
            'orgWidth'=>$tmpArr[0],
            'orgHeight'=>$tmpArr[1],
            'orgRot'=>$arr['settings']['style']['deg'],
            'orgFlipped'=>$arr['settings']['style']['flip']??FALSE,
            'quality'=>90,
            'maxDim'=>$arr['maxDim']??$arr['settings']['style']['maxDim']??$arr['style']['maxDim']??NULL,
            'minDim'=>$arr['minDim']??$arr['settings']['style']['minDim']??$arr['style']['minDim']??0,
            'max-width'=>$arr['settings']['style']['max-width']??$arr['style']['max-width']??NULL,
            'max-height'=>$arr['settings']['style']['max-height']??$arr['style']['max-height']??NULL,
            ];
        // create image from file
        $orgImage=FALSE;
        try{
            if (mb_strpos($imgPropArr['fileType'],'/png')!==FALSE){
                $orgImage=imagecreatefrompng($imgPropArr['sourceFile']);
            } else if (mb_strpos($imgPropArr['fileType'],'/gif')!==FALSE){
                $orgImage=imagecreatefromgif($imgPropArr['sourceFile']);
            } else if (mb_strpos($imgPropArr['fileType'],'/bmp')!==FALSE){
                $orgImage=imagecreatefrombmp($imgPropArr['sourceFile']);
            } else if (mb_strpos($imgPropArr['fileType'],'/webp')!==FALSE){
                if (function_exists('imagecreatefromwebp')){
                    $orgImage=imagecreatefromwebp($imgPropArr['sourceFile']);
                } else {
                    return 'Can\'t process webp-image, function imagecreatefromwebp() does not exist....';
                }
            } else if (mb_strpos($imgPropArr['fileType'],'/jpg')!==FALSE || mb_strpos($imgPropArr['fileType'],'/jpeg')!==FALSE){
                $orgImage=imagecreatefromjpeg($imgPropArr['sourceFile']);
            } else {
                $string=$this->oc['SourcePot\Datapool\Root']->file_get_contents_utf8($entry['Params']['TmpFile']['Source']);
                if ($this->isBase64Encoded($string)){$string=base64_decode($string);}
                $orgImage=@imagecreatefromstring($string);
                if ($orgImage===FALSE){
                    return 'Failed to create image';
                }
            }
        } catch(\Exception $e) {
            $this->oc['logger']->log('warning','Function "{class} &rarr; {function}()" caught exception {message}.',['class'=>__CLASS__,'function'=>__FUNCTION__,'message'=>$e->getMessage()]);
            return $arr;
        }
        if (empty($orgImage)){
            return 'Failed to create image';
        }
        // the image is scaled before it is rotated: for a rotation by 90° or 270° the width limit applies to the original height and vice versa
        if ($imgPropArr['absSinRot']>0.5){
            [$imgPropArr['max-width'],$imgPropArr['max-height']]=[$imgPropArr['max-height'],$imgPropArr['max-width']];
        }
        // get minimum scaler if scaling-up if minDim is set
        if ($imgPropArr['orgWidth']<$imgPropArr['minDim']){
            $scaler=$imgPropArr['minDim']/$imgPropArr['orgWidth'];
            $imgPropArr['scaler']=($imgPropArr['scaler']<$scaler)?$scaler:$imgPropArr['scaler'];
        }
        if ($imgPropArr['orgHeight']<$imgPropArr['minDim']){
            $scaler=$imgPropArr['minDim']/$imgPropArr['orgHeight'];
            $imgPropArr['scaler']=($imgPropArr['scaler']<$scaler)?$scaler:$imgPropArr['scaler'];
        }
        // get maximum scaler from max-width, max-height
        if ($imgPropArr['orgWidth']>$imgPropArr['max-width'] && $imgPropArr['max-width']!==NULL){
            $scaler=$imgPropArr['max-width']/$imgPropArr['orgWidth'];
            $imgPropArr['scaler']=($imgPropArr['scaler']>$scaler)?$scaler:$imgPropArr['scaler'];
        }
        if ($imgPropArr['orgHeight']>$imgPropArr['max-height'] && $imgPropArr['max-height']!==NULL){
            $scaler=$imgPropArr['max-height']/$imgPropArr['orgHeight'];
            $imgPropArr['scaler']=($imgPropArr['scaler']>$scaler)?$scaler:$imgPropArr['scaler'];
        }
        // reduce scale if height of width larger than maxDim
        if ($imgPropArr['orgWidth']>$imgPropArr['maxDim'] && $imgPropArr['maxDim']!==NULL){
            $scaler=$imgPropArr['maxDim']/$imgPropArr['orgWidth'];
            $imgPropArr['scaler']=($imgPropArr['scaler']>$scaler)?$scaler:$imgPropArr['scaler'];
        }
        if ($imgPropArr['orgHeight']>$imgPropArr['maxDim'] && $imgPropArr['maxDim']!==NULL){
            $scaler=$imgPropArr['maxDim']/$imgPropArr['orgHeight'];
            $imgPropArr['scaler']=($imgPropArr['scaler']>$scaler)?$scaler:$imgPropArr['scaler'];
        }
        // scale image
        if ($imgPropArr['scaler']===1){
            $newImage=$orgImage;
        } else {
            $imgPropArr['newWidth']=intval($imgPropArr['scaler']*$imgPropArr['orgWidth']);
            $imgPropArr['newHeight']=intval($imgPropArr['scaler']*$imgPropArr['orgHeight']);
            $newImage=imagecreatetruecolor($imgPropArr['newWidth'],$imgPropArr['newHeight']);
            imagecopyresampled($newImage,$orgImage,0,0,0,0,$imgPropArr['newWidth'],$imgPropArr['newHeight'],$imgPropArr['orgWidth'],$imgPropArr['orgHeight']);
        }
        imagealphablending($newImage,TRUE); 
        // rotate image
        if ($imgPropArr['orgRot']!==0){
            $newImage=imagerotate($newImage,$imgPropArr['orgRot'],0);
        }
        // flip image
        if (!empty($imgPropArr['orgFlipped'])){
            imageflip($newImage,$imgPropArr['orgFlipped']);
        }
        // save to target
        $html='';
        $imageTagArr=$arr['tag']??[];
        $imageTagArr['tag']='img';
        $imageTagArr['title']=$entry['Params']['TmpFile']['Name'];
        $imageTagArr['id']=$this->oc['SourcePot\Datapool\Tools\MiscTools']->getHash($imgPropArr);
        if (isset($arr['containerId'])){$imageTagArr['container-id']=$arr['containerId'];}
        if (empty($arr['encodeBase64'])){
            imagejpeg($newImage,$arr['targetFile'],$imgPropArr['quality']);
            chmod($arr['targetFile'],0774);
            $orgImage=NULL;
            $newImage=NULL;
            if (empty($arr['returnImgFileOnly'])){
                $imageTagArr['src']=$arr['src'];
                $dims=getimagesize($arr['targetFile']);
                $imageTagArr['orgwidth']=$dims[0];
                $imageTagArr['orgheight']=$dims[1];
                $html=$this->oc['SourcePot\Datapool\Foundation\Element']->element($imageTagArr);
                if (!empty($arr['Date'])){$html.='<p class="imgOverlay">'.$arr['Date'].'</p>';}
            } else {
                return $arr['src'];
            }
        } else {
            ob_start();
            imagejpeg($newImage);
            $imagedata=ob_get_contents();
            ob_end_clean();
            $imageTagArr['src']='data:image/png;base64,'.base64_encode($imagedata);
            $imageTagArr['keep-element-content']=TRUE;
            $html.=$this->oc['SourcePot\Datapool\Foundation\Element']->element($imageTagArr);
        }
        return $html;
    }
        
    /**
    * Sets rotation (deg, counter-clockwise as used by imagerotate()) and flip from the image's EXIF orientation.
    * Without EXIF orientation, the style class is used: the classes set by ExifTools stand for an EXIF orientation,
    * any other class is read as "rotate<deg clockwise>" plus "flippedX", "flippedY" or "flippedXY".
    */
    private function stylestyleClass2style(array $arr, string $file=''):array
    {
        $styleClass=trim(strval($arr['styleClass']??''));
        $exif=$this->addExif2entry([],$file)['exif']??[];
        $orientation=$exif['Orientation']??self::STYLE_CLASS_ORIENTATION[$styleClass]??NULL;
        $arr['settings']['style']['deg']=0;
        unset($arr['settings']['style']['flip']);
        if ($orientation!==NULL){
            // rotation
            if ($orientation===8 || $orientation===7){
                $arr['settings']['style']['deg']=90;
            } else if ($orientation===3 || $orientation===4){
                $arr['settings']['style']['deg']=180;
            } else if ($orientation===6 || $orientation===5){
                $arr['settings']['style']['deg']=270;
            }
            // mirrored
            if ($orientation===2 || $orientation===4){
                $arr['settings']['style']['flip']=IMG_FLIP_HORIZONTAL;
            } else if ($orientation===7 || $orientation===5){
                $arr['settings']['style']['flip']=IMG_FLIP_VERTICAL;
            }
        } else {
            preg_match('/rotate(\d+)/',$styleClass,$match);
            $arr['settings']['style']['deg']=(360-intval($match[1]??0)%360)%360;
            if (strpos($styleClass,'flippedXY')!==FALSE){
                $arr['settings']['style']['flip']=IMG_FLIP_BOTH;
            } else if (strpos($styleClass,'flippedX')!==FALSE){
                $arr['settings']['style']['flip']=IMG_FLIP_HORIZONTAL;
            } else if (strpos($styleClass,'flippedY')!==FALSE){
                $arr['settings']['style']['flip']=IMG_FLIP_VERTICAL;
            }
        }
        return $arr;
    }

    private function isBase64Encoded($data):bool
    {
        if (preg_match('%^[a-zA-Z0-9/+]*={0,2}$%',$data)){
            return TRUE;
        } else {
            return FALSE;
        }
    }

    public function addGPano2entry(array $entry,string $file):array
    {
        $endNeedle='</x:xmpmeta>';
        $fileContent=file_get_contents($file);
        if (str_contains($fileContent?:'','GPano=')){
            // extract GPano section
            $startPos=strpos($fileContent,'<x:xmpmeta');
            $endPos=strpos($fileContent,$endNeedle);
            $length=($endPos+strlen($endNeedle))-$startPos;
            $xml=substr($fileContent,$startPos,$length);
            // parse xml
            $GPano=[];
            $GPanoComps=explode('GPano:',$xml);
            array_shift($GPanoComps);
            foreach($GPanoComps as $GPanoStr){
                preg_match('/([^=]+)="([^"]+)"/',$GPanoStr,$matches);
                if (!isset($matches[0])){continue;}
                $GPano[$matches[1]]=$matches[2];
            }
            $entry['Params']['GPano']=$GPano;
        }
        return $entry;
    }
    
    public function addTmpFile(array $arr):array
    {
        $tmpDir=$this->oc['SourcePot\Datapool\Foundation\Filespace']->getTmpDir();
        $tmpFileName=$this->oc['SourcePot\Datapool\Tools\MiscTools']->getHash($arr['selector'],TRUE);
        $sourceFile=$this->oc['SourcePot\Datapool\Foundation\Filespace']->selector2file($arr['selector']);
        if (is_file($sourceFile) && !empty($arr['selector']['Params']['File']['Extension'])){
            // the tmp dir is served by the web server: never keep an extension it could execute (e.g. ".php")
            $tmpExtension=$this->oc['SourcePot\Datapool\Foundation\Filespace']->safePublicExtension($arr['selector']['Params']['File']['Extension']);
            $tmpFile=$tmpDir.$tmpFileName.'.'.$tmpExtension;
            $this->oc['SourcePot\Datapool\Foundation\Filespace']->tryCopy($sourceFile,$tmpFile,self::TMP_FILE_PERMISSIONS);
            $arr['selector']['Params']['TmpFile']=$arr['selector']['Params']['File'];
            if ($tmpExtension!==strtolower($arr['selector']['Params']['File']['Extension'])){
                $arr['selector']['Params']['TmpFile']['Extension']=$tmpExtension;
                $arr['selector']['Params']['TmpFile']['MIME-Type']='application/octet-stream';
            }
        } else if(isset($arr['selector']['Content']['Html'])){
            // never serve html from the public tmp dir, it is shown in a sandboxed iframe by getObj()
            $tmpExtension=$this->oc['SourcePot\Datapool\Foundation\Filespace']->safePublicExtension('html');
            $tmpFile=$tmpDir.$tmpFileName.'.'.$tmpExtension;
            file_put_contents($tmpFile,$arr['selector']['Content']['Html']);
            chmod($tmpFile,self::TMP_FILE_PERMISSIONS);
            $arr['selector']['Params']['TmpFile']['Extension']=$tmpExtension;
            $arr['selector']['Params']['TmpFile']['MIME-Type']='application/xhtml+xml';
        } else if(isset($arr['selector']['Content']['Plain'])){
            $tmpFile=$tmpDir.$tmpFileName.'.txt';
            file_put_contents($tmpFile,$arr['selector']['Content']['Plain']);
            chmod($tmpFile,self::TMP_FILE_PERMISSIONS);
            $arr['selector']['Params']['TmpFile']['Extension']='txt';
            $arr['selector']['Params']['TmpFile']['MIME-Type']='text/plain';
        } else {
            return $arr;
        }
        $arr['selector']['Params']['TmpFile']['Source']=$tmpFile;
        return $arr;
    }
    
    public function addExif2entry(array $entry,string $file):array
    {
        $entry['exif']=[];   
        if (!is_file($file)){
            // no attched file
        } else if (function_exists('exif_read_data')){
            $exif=@exif_read_data($file,'IFD0');
            $entry['exif']=$exif?:[];
        } else {
            $this->oc['logger']->log('warning','Exif Function "exif_read_data" missing',[]);   
        }
        return $entry;
    }

}
?>
