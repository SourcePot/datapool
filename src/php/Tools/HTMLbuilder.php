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

class HTMLbuilder{
    
    private $oc=[];

    private const SHOW_FILTER_OPTION_COUNT=20;
    private const MAX_SELECT_OPTION_COUNT=10000;
    private const MAX_ROW_COUNT=999;
    private const MAX_PREV_WIDTH=300;
    private const MAX_PREV_HEIGHT=150;
    private const APPROVE_STYLE=['border'=>'2px solid var(--green)'];
    private const DECLINE_STYLE=['border'=>'2px solid var(--redH)'];
    private const SET_ACCESS_BYTE_INFO="Security relevant setting!\nNew Privileges will become active at the next user login.";

    private const PRESENTATION_SETTINGS_INFO=[
        'SECURITY ADVICE'=>[
            'If a "Key filter" leads to multiple entries with sub-keys "tag" and "element-content" set, an html-element will bey created from all sub-keys.',
            'There is no filtering applied. Ensure the values are trustworthy to prevent XSS attacks.',
        ],
        'Styling'=>[
            'You can apply a style in the field "Style" such as "width:90vw;height:60vh;max-height:60vh;".',
            'Use e.g. <b>"maxDim:470;"</b> to set the pixel limit of an image to less or equal 470px. In contrast to "max-width" "maxDim" reduces the image size.',
        ],
        'Example'=>[
            '<b>Entry key</b> = "Params" and <b>Key filter</b> = "Item link"',
            '...will create a html button, if the respective feed item entry created by class Feeds contains a link. This is safe as long as the class Feeds is safe and trustworthy.'
        ]
    ];
    
    private const BUTTONS=[
        'test'=>['key'=>['test'],'title'=>'Test run','hasCover'=>FALSE,'element-content'=>'Test','keep-element-content'=>TRUE,'tag'=>'button','requiredRight'=>FALSE,'requiresFile'=>FALSE,'excontainer'=>FALSE],
        'edit'=>['key'=>['edit'],'title'=>'Edit','hasCover'=>FALSE,'element-content'=>'&#9998;','keep-element-content'=>TRUE,'tag'=>'button','requiredRight'=>'Write','requiresFile'=>FALSE,'style'=>[],'excontainer'=>FALSE],
        'show'=>['key'=>['show'],'title'=>'Show','hasCover'=>FALSE,'element-content'=>'&#10003;','keep-element-content'=>TRUE,'tag'=>'button','requiredRight'=>'Write','requiresFile'=>FALSE,'style'=>[],'excontainer'=>FALSE],
        'print'=>['key'=>['print'],'title'=>'Print','hasCover'=>FALSE,'element-content'=>'&#10064;','keep-element-content'=>TRUE,'tag'=>'button','requiredRight'=>FALSE,'requiresFile'=>FALSE,'style'=>[],'excontainer'=>TRUE],
        'run'=>['key'=>['run'],'title'=>'Run','hasCover'=>FALSE,'element-content'=>'Run','keep-element-content'=>TRUE,'tag'=>'button','requiredRight'=>FALSE,'requiresFile'=>FALSE,'excontainer'=>TRUE],
        'add'=>['key'=>['add'],'title'=>'Add this entry','hasCover'=>FALSE,'element-content'=>'+','keep-element-content'=>TRUE,'tag'=>'button','requiredRight'=>FALSE,'requiresFile'=>FALSE],
        'save'=>['key'=>['save'],'title'=>'Save this entry','hasCover'=>FALSE,'element-content'=>'&check;','keep-element-content'=>TRUE,'tag'=>'button','requiredRight'=>'Write','requiresFile'=>FALSE],
        'upload'=>['key'=>['upload'],'title'=>'Upload file','hasCover'=>FALSE,'element-content'=>'Upload','keep-element-content'=>TRUE,'tag'=>'button','requiredRight'=>'Write','requiresFile'=>FALSE,'excontainer'=>FALSE],
        'download'=>['key'=>['download'],'title'=>'Download attached file','hasCover'=>FALSE,'element-content'=>'&#8892;','keep-element-content'=>TRUE,'tag'=>'button','requiredRight'=>'Read','requiresFile'=>TRUE,'excontainer'=>TRUE],
        'download all'=>['key'=>['download all'],'title'=>'Download all attached file','hasCover'=>FALSE,'element-content'=>'&#8892;','keep-element-content'=>TRUE,'tag'=>'button','requiredRight'=>'Read','requiresFile'=>FALSE,'excontainer'=>TRUE],
        'export'=>['key'=>['export'],'title'=>'Export all selected entries','hasCover'=>FALSE,'element-content'=>'&#9842;','keep-element-content'=>TRUE,'tag'=>'button','requiredRight'=>'Read','requiresFile'=>FALSE,'excontainer'=>TRUE],
        'select'=>['key'=>['select'],'title'=>'Select entry','hasCover'=>FALSE,'element-content'=>'&#10022;','keep-element-content'=>TRUE,'tag'=>'button','requiredRight'=>'Read','excontainer'=>TRUE],
        'approve'=>['key'=>['approve'],'title'=>'Approve entry','hasCover'=>FALSE,'element-content'=>'&check;','keep-element-content'=>TRUE,'tag'=>'button','requiredRight'=>'Write','style'=>['font-size'=>'2rem','color'=>'green'],'excontainer'=>FALSE],
        'decline'=>['key'=>['decline'],'title'=>'Decline entry','hasCover'=>FALSE,'element-content'=>'&#10006;','keep-element-content'=>TRUE,'tag'=>'button','requiredRight'=>'Write','style'=>['font-size'=>'2rem','color'=>'red'],'excontainer'=>FALSE],
        'delete'=>['key'=>['delete'],'title'=>'Delete entry','hasCover'=>TRUE,'element-content'=>'&coprod;','keep-element-content'=>TRUE,'tag'=>'button','requiredRight'=>'Write','style'=>[],'excontainer'=>FALSE],
        'remove'=>['key'=>['remove'],'title'=>'Remove attached file only','hasCover'=>TRUE,'element-content'=>'&xcup;','keep-element-content'=>TRUE,'tag'=>'button','requiredRight'=>'Write','requiresFile'=>TRUE,'style'=>[],'excontainer'=>FALSE],
        'delete all'=>['key'=>['delete all'],'title'=>'Delete all selected entries','hasCover'=>TRUE,'element-content'=>'Delete all selected','keep-element-content'=>TRUE,'tag'=>'button','requiredRight'=>FALSE,'style'=>[],'excontainer'=>FALSE],
        'moveUp'=>['key'=>['moveUp'],'title'=>'Move entry down','hasCover'=>FALSE,'element-content'=>'&#9660;','keep-element-content'=>TRUE,'tag'=>'button','requiredRight'=>'Write','style'=>['margin'=>0]],
        'moveDown'=>['key'=>['moveDown'],'title'=>'Move entry up','hasCover'=>FALSE,'element-content'=>'&#9650;','keep-element-content'=>TRUE,'tag'=>'button','requiredRight'=>'Write','style'=>['margin'=>0]],
        'archive'=>['key'=>['archive'],'title'=>'Sets the expiry date to latest possible','hasCover'=>FALSE,'element-content'=>'&infin;','keep-element-content'=>TRUE,'tag'=>'button','requiredRight'=>'Write','style'=>[],'excontainer'=>FALSE],
    ];

    private const APP_OPTIONS=[
        'SourcePot\Datapool\Tools\GeoTools|getMapHtml'=>'getMapHtml()',
        'SourcePot\Datapool\Foundation\Container|entryEditor|container'=>'entryEditor()',
        'SourcePot\Datapool\Foundation\Container|comments'=>'comments()',
        'SourcePot\Datapool\Tools\HTMLbuilder|entryControls'=>'entryControls()',
        'SourcePot\Datapool\Tools\HTMLbuilder|deleteBtn'=>'deleteBtn()',
        'SourcePot\Datapool\Tools\HTMLbuilder|downloadBtn'=>'downloadBtn()',
        'SourcePot\Datapool\Tools\HTMLbuilder|selectBtn'=>'selectBtn()',
        'SourcePot\Datapool\Tools\HTMLbuilder|archiveBtn'=>'archiveBtn()',
        'SourcePot\Datapool\Tools\MediaTools|getPreview'=>'getPreview()',
        'SourcePot\Datapool\Foundation\User|ownerAbstract'=>'ownerAbstract()',
        'SourcePot\Datapool\Foundation\Access|accessInfoHtml'=>'accessInfoHtml()',
    ];
        
    private $keyCache=[];
    
    public function __construct(array $oc)
    {
        $this->oc=$oc;
    }

    public function loadOc(array $oc):void
    {
        $this->oc=$oc;
    }
    
    public function getBtns(array $arr):array
    {
        if (isset(self::BUTTONS[$arr['cmd']])){
            $arr=array_merge(self::BUTTONS[$arr['cmd']],$arr);
        }
        return $arr;
    }
    
    public function traceHtml(string $msg='This has happend:'):string
    {
        $trace=debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,5);
        $mgHtml=$this->oc['SourcePot\Datapool\Foundation\Element']->element(['tag'=>'p','element-content'=>$msg]);   
        $html='';
        for($index=1;$index<4;$index++){
            if (!isset($trace[$index])){break;}
            $html.='<li>'.($trace[$index]['class']??'').'::'.$trace[$index]['function'].'() '.($trace[$index-1]['line']??'').'</li>';
        }
        $html=$this->oc['SourcePot\Datapool\Foundation\Element']->element(['tag'=>'ol','element-content'=>$html,'keep-element-content'=>TRUE]);
        $html=$mgHtml.$html;
        return $html;
    }
    
    private function arr2id(array $arr):string
    {
        $toHash=[$arr['callingClass'],$arr['callingFunction'],$arr['key']];
        return $this->oc['SourcePot\Datapool\Tools\MiscTools']->getHash($toHash);
    }
    
    public function arr2html(array $arr, string $class='md'):string
    {
        $html='';
        foreach($arr as $h2=>$pArr){
            $html.=(empty($h2) || (is_int($h2)))?'':$this->oc['SourcePot\Datapool\Foundation\Element']->element(['tag'=>(is_array($pArr))?'h2':'h3','element-content'=>$h2,'keep-element-content'=>TRUE,'class'=>$class]);
            foreach((is_array($pArr))?$pArr:[$pArr] as $h3=>$p){
                $html.=(empty($h3) || is_int($h3))?'':$this->oc['SourcePot\Datapool\Foundation\Element']->element(['tag'=>'h3','element-content'=>$h3,'keep-element-content'=>TRUE,'class'=>$class]);
                $html.=$this->oc['SourcePot\Datapool\Foundation\Element']->element(['tag'=>'p','element-content'=>$p,'keep-element-content'=>TRUE,'class'=>$class]);
            }
        }
        return $html;
    }

    public function element(array $arr):string
    {
        return $this->oc['SourcePot\Datapool\Foundation\Element']->element($arr);
    }

    public function table(array $arr,bool $returnArr=FALSE):string|array
    {
        $html='';
        $styles=['trStyle'=>[]];
        $firstRow=current($arr['matrix']??[]);
        if (!empty($firstRow) && is_array($firstRow)){
            $indexArr=['x'=>0,'y'=>0];
            $tableArr=['tag'=>'table','keep-element-content'=>TRUE,'element-content'=>''];
            if (isset($arr['id'])){$tableArr['id']=$arr['id'];}
            if (isset($arr['style'])){$tableArr['style']=$arr['style'];}
            if (isset($arr['title'])){$tableArr['title']=$arr['title'];}
            $tbodyArr=['tag'=>'tbody','keep-element-content'=>TRUE];
            if (isset($arr['class'])){
                $tableArr['class']=$tbodyArr['class']=$arr['class'];
            }
            if (!empty($arr['caption']) && empty($arr['hideCaption'])){
                $captionArr=['tag'=>'caption','keep-element-content'=>TRUE,'element-content'=>$arr['caption']];
                if (isset($arr['class'])){$captionArr['class']=$arr['class'];}
                $tableArr['element-content'].=$this->oc['SourcePot\Datapool\Foundation\Element']->element($captionArr);
            }
            foreach($arr['matrix'] as $rowLabel=>$rowArr){
                $indexArr['x']=0;
                $indexArr['y']++;
                // check for empty rows before the row style is added, otherwise no row is ever empty
                if (!empty($arr['skipEmptyRows']) && empty($rowArr)){continue;}
                $rowArr['trStyle']=$rowArr['trStyle']??$styles['trStyle'];
                if (empty($arr['hideKeys'])){$rowArr=[' Key '=>$rowLabel]+$rowArr;}
                $trArr=['tag'=>'tr','keep-element-content'=>TRUE,'element-content'=>'','style'=>$rowArr['trStyle']];
                $trHeaderArr=['tag'=>'tr','keep-element-content'=>TRUE,'element-content'=>''];
                foreach($rowArr as $colLabel=>$cell){
                    if (is_object($cell)){$cell='{object}';}
                    if (isset($styles[$colLabel])){
                        continue;
                    }
                    if (empty($arr['thKeepCase'])){
                        $colLabel=ucfirst(strval($colLabel));
                    } else {
                        $colLabel=strval($colLabel);
                    }
                    $indexArr['x']++;
                    $thArr=['tag'=>'th','element-content'=>$colLabel,'keep-element-content'=>!empty($arr['keep-element-content'])];
                    $tdArr=['tag'=>'td','cell'=>$indexArr['x'].'-'.$indexArr['y'],'keep-element-content'=>!empty($arr['keep-element-content'])];
                    if (isset($cell['tdStyle'])){
                        $tdArr['style']=$cell['tdStyle'];
                        unset($cell['tdStyle']);
                    }
                    if (isset($arr['class'])){
                        $trHeaderArr['class']=$trArr['class']=$thArr['class']=$tdArr['class']=$arr['class'];
                    }
                    if (is_array($cell)){
                        $tdArr['element-content']=$this->oc['SourcePot\Datapool\Foundation\Element']->element($cell);
                    } else {
                        $cell=strval($cell);
                        if (empty($arr['keep-element-content'])){
                            $cell=htmlspecialchars_decode($cell,ENT_QUOTES);
                        }
                        $tdArr['element-content']=$cell;
                    }
                    $trHeaderArr['element-content'].=$this->oc['SourcePot\Datapool\Foundation\Element']->element($thArr);
                    $trArr['element-content'].=$this->oc['SourcePot\Datapool\Foundation\Element']->element($tdArr);
                } // loop through columns
                if (!isset($tbodyArr['element-content'])){
                    if (empty($arr['hideHeader'])){
                        $tbodyArr['element-content']=$this->oc['SourcePot\Datapool\Foundation\Element']->element($trHeaderArr);
                    } else {
                        $tbodyArr['element-content']='';
                    }
                }
                $tbodyArr['element-content'].=$this->oc['SourcePot\Datapool\Foundation\Element']->element($trArr);
            } // loop through rows
            $tableArr['element-content'].=$this->oc['SourcePot\Datapool\Foundation\Element']->element($tbodyArr);
            $html.=$this->oc['SourcePot\Datapool\Foundation\Element']->element($tableArr);
        } // if !empty matrix  
        if ($returnArr){
            return ['html'=>$html];
        } else {
            return $html;
        }
    }
    
    public function select(array $arr,bool $returnArr=FALSE):string|array
    {
        if (!isset($arr['key'])){
            throw new \ErrorException('Function '.__FUNCTION__.': Missing key-key in argument arr',0,E_ERROR,__FILE__,__LINE__);
        }
        if (is_array($arr['key'])){
            $key=implode(\SourcePot\Datapool\Root::ONEDIMSEPARATOR,$arr['key']);
        } else {
            $key=$arr['key'];
        }
        $inputId=$this->arr2id($arr).'input';
        $triggerId=$this->arr2id($arr).'btn';    
        $html='';
        if (!empty($arr['options'])){
            // create label
            if (!empty($arr['label'])){
                $inputArr=$arr;
                $inputArr['tag']='label';
                $inputArr['for']=$inputId;
                $inputArr['element-content']=$arr['label'];
                $html.=$this->oc['SourcePot\Datapool\Foundation\Element']->element($inputArr);
                unset($arr['label']);
            }
            // create select
            $selected='';
            if (isset($arr['selected'])){
                $selected=$arr['selected'];
                unset($arr['selected']);
            }
            if (isset($arr['value'])){
                $selected=$arr['value'];
                unset($arr['value']);
            }
            if (!isset($arr['options'][$selected]) && !empty($selected)){
                $arr['options'][$selected]=$selected;
                $arr['style']['border']='1px solid var(--red)';
            }
            $toReplace=[];
            $selectArr=$arr;
            if (!empty($arr['hasSelectBtn'])){$selectArr['trigger-id']=$triggerId;}
            $selectArr['tag']='select';
            $selectArr['id']=$inputId;
            $selectArr['value']=$selected;
            $selectArr['element-content']='{{options}}';
            $selectArr['keep-element-content']=TRUE;
            $html.=$this->oc['SourcePot\Datapool\Foundation\Element']->element($selectArr);
            // create options
            $toReplace['{{options}}']='';
            $optionCount=0;
            // options only need these attributes, not the complete select definition
            $optionTemplate=['tag'=>'option','dontTranslateValue'=>TRUE];
            foreach(['class','keep-element-content'] as $optionKey){
                if (isset($arr[$optionKey])){$optionTemplate[$optionKey]=$arr[$optionKey];}
            }
            foreach($arr['options'] as $name=>$label){
                $optionArr=$optionTemplate;
                if (strval($name)===strval($selected)){
                    $optionArr['selected']=TRUE;
                }
                if (strval($name)==='useValue'){$optionArr['title']='Use value provided';}
                $optionArr['value']=$name;
                $optionArr['element-content']=$label;
                $toReplace['{{options}}'].=$this->oc['SourcePot\Datapool\Foundation\Element']->element($optionArr);
                $optionCount++;
                if ($optionCount>=self::MAX_SELECT_OPTION_COUNT){
                    $this->oc['logger']->log('notice','Html selector reached option limit. Not all options are shown.',[]);
                    $noticeOption=$this->oc['SourcePot\Datapool\Foundation\Element']->element(['tag'=>'option','value'=>'','element-content'=>'Cut off: option limit '.self::MAX_SELECT_OPTION_COUNT.' reached!','style'=>['border-bottom'=>'var(--red)','color'=>'var(--redH)','font-weight'=>'bold'],'title'=>'LIMIT REACHED']);
                    $toReplace['{{options}}']=$noticeOption.$toReplace['{{options}}'];
                    break;
                }            
            }
            foreach($toReplace as $needle=>$value){
                $html=str_replace($needle,$value,$html);
            }
            if (count($arr['options'])>self::SHOW_FILTER_OPTION_COUNT && !empty($selectArr['id'])){
                $filterArr=['tag'=>'input','type'=>'text','placeholder'=>'filter','key'=>['filter'],'class'=>'filter','id'=>'filter-'.$selectArr['id'],'excontainer'=>TRUE,'style'=>['width'=>'2rem','min-width'=>'unset'],'callingClass'=>$arr['callingClass'],'callingFunction'=>$arr['callingFunction']];
                $html.=$this->oc['SourcePot\Datapool\Foundation\Element']->element($filterArr);
                $countArr=['tag'=>'p','element-content'=>count($arr['options']),'class'=>'filter','id'=>'count-'.$selectArr['id']];
                $html.=$this->oc['SourcePot\Datapool\Foundation\Element']->element($countArr);
            }
            if (isset($selectArr['trigger-id'])){
                $html.=$this->oc['SourcePot\Datapool\Foundation\Element']->element(['tag'=>'button','element-content'=>'*','key'=>['select'],'value'=>$key,'id'=>$triggerId,'callingClass'=>$arr['callingClass'],'callingFunction'=>$arr['callingFunction']]);
            }
        }
        if ($returnArr){
            $arr['html']=$html;
            return $arr;
        } else {
            return $html;
        }
    }
    
    public function tableSelect(array $arr):string
    {
        foreach($this->oc['SourcePot\Datapool\Foundation\Database']->getDbInfo() as $table=>$tableDef){
            $arr['options'][$table]=ucfirst($table);
        }
        return $this->select($arr);
    }
    
    public function keySelect(array $arr,array $appendOptions=[]):string
    {
        if (empty($arr['Source'])){
            return '';
        }
        $arr['value']=$arr['value']??'';
        $stdKeys=$keys=$this->oc['SourcePot\Datapool\Foundation\Database']->getEntryTemplate($arr['Source']);
        $selector=$this->oc['SourcePot\Datapool\Tools\MiscTools']->arr2selector($arr,['Source'=>FALSE,'Group'=>FALSE,'Folder'=>FALSE,'Name'=>FALSE,'EntryId'=>FALSE,'Type'=>FALSE,'Read'=>FALSE,'Write'=>FALSE,'app'=>'']);
        $requestId=$this->oc['SourcePot\Datapool\Tools\MiscTools']->getHash($selector,TRUE).(empty($arr['standardColumsOnly'])?'ALL':'STANDARD');
        if (isset($this->keyCache[$requestId])){
            // get options from cache
            $keys=$this->keyCache[$requestId];
        } else {
            // get available keys from two random sample entries
            $rowCount=$this->oc['SourcePot\Datapool\Foundation\Database']->getRowCount($selector,TRUE,'Read',FALSE,TRUE,FALSE,FALSE,TRUE);
            for($i=0;$i<2;$i++){
                $offset=($rowCount>1)?random_int(0,$rowCount-1):0;
                foreach($this->oc['SourcePot\Datapool\Foundation\Database']->entryIterator($selector,TRUE,'Read',FALSE,TRUE,1,$offset) as $tmpEntry){
                    $keys+=$this->oc['SourcePot\Datapool\Tools\MiscTools']->arr2flat($tmpEntry);
                }                
            }
            $this->keyCache[$requestId]=$keys;
        }
        $arr['keep-element-content']=TRUE;
        $arr['options']=(empty($arr['addSourceValueColumn']))?[]:['useValue'=>'&#9998;'];
        $arr['options']+=(empty($arr['addColumns']))?[]:$arr['addColumns'];
        $sampleValue='';
        foreach($keys as $key=>$value){
            if (!empty($arr['standardColumsOnly']) && !isset($stdKeys[$key])){continue;}
            if ($key==$arr['value'] && !empty($arr['showSample'])){
                $sampleValue=(is_array($value))?'':strval($value);
            }
            $arr['options'][$key]=$this->oc['SourcePot\Datapool\Tools\MiscTools']->flatKey2label($key);
            $keyComps=explode(\SourcePot\Datapool\Root::ONEDIMSEPARATOR,$key);
            while(count($keyComps)>1 && !empty($arr['addParentKeys'])){
                array_pop($keyComps);
                $key=implode(\SourcePot\Datapool\Root::ONEDIMSEPARATOR,$keyComps);
                $arr['options'][$key]=$this->oc['SourcePot\Datapool\Tools\MiscTools']->flatKey2label($key);
            }    
        }
        $arr['options']+=$appendOptions;
        ksort($arr['options']);
        $html=$this->select($arr);
        if (!empty($sampleValue)){
            if (strlen($sampleValue)>40){
                $sampleValue=substr($sampleValue,0,37).'...';
            }
            $html.=$this->oc['SourcePot\Datapool\Foundation\Element']->element(['tag'=>'p','class'=>'sample','element-content'=>$sampleValue]);
        }
        return $html;
    }
    
    public function canvasElementSelect(array $arr):string
    {
        if (empty($arr['canvasCallingClass'])){
            throw new \ErrorException('Function '.__FUNCTION__.': Argument arr[canvasCallingClass] is missing but required.',0,E_ERROR,__FILE__,__LINE__);
        }
        $canvasElements=$this->oc['SourcePot\Datapool\Foundation\DataExplorer']->getCanvasElements($arr['canvasCallingClass']);
        foreach($canvasElements as $key=>$canvasEntry){
            if (empty($canvasEntry['Content']['Selector']['Source'])){
                continue;
            }
            // $key is the label, made unique by getCanvasElements() if several canvas elements share a label
            $arr['options'][$canvasEntry['EntryId']]=($canvasEntry['Content']['Style']['Text']==='&empty;')?'__BLACKHOLE__':$key;
        }
        return $this->select($arr);
    }

    public function getClientInfo(array $arr):string
    {
        return $this->oc['SourcePot\Datapool\Foundation\ClientAccess']->getClientInfo($arr);
    }
    
    public function preview(array $arr):array
    {
        return $this->oc['SourcePot\Datapool\Tools\MediaTools']->getPreview($arr);
    }
    
    public function btn(array $arr=[]):string
    {
        $html='';
        $defaultValues=['Source'=>FALSE,'Group'=>FALSE,'Folder'=>FALSE,'Name'=>FALSE,'EntryId'=>FALSE,'Read'=>0,'Write'=>0,'Owner'=>'SYSTEM','app'=>''];
        if (isset($arr['cmd'])){
            $defaultValues['app']=$arr['app']??$arr['callingClass']??'';
            $arr['callingClass']=__CLASS__;
            $arr['callingFunction']=__FUNCTION__;
            // compile button
            $arr['key']=[$arr['cmd']];
            $arr['selector']=$this->oc['SourcePot\Datapool\Tools\MiscTools']->arr2selector($arr['selector'],$defaultValues);
            $arr['source']=$arr['selector']['Source'];
            $arr['entry-id']=$arr['selector']['EntryId'];
            $arr['value']=$arr['value']??$arr['selector']['EntryId'];
            $arr=$this->oc['SourcePot\Datapool\Foundation\Element']->addNameIdAttr($arr);
            // check for button failure
            $btnFailed=FALSE;
            if (isset(self::BUTTONS[$arr['cmd']])){
                // the button definition wins, except for a title provided by the caller
                $callerTitle=$arr['title']??NULL;
                $arr=array_replace_recursive($defaultValues,$arr,self::BUTTONS[$arr['cmd']]);
                if ($callerTitle!==NULL){$arr['title']=$callerTitle;}
                if (!empty($arr['requiredRight'])){
                    $hasAccess=$this->oc['SourcePot\Datapool\Foundation\Access']->access($arr['selector'],$arr['requiredRight']);
                    if (empty($hasAccess)){$btnFailed='Access denied';}
                }
                if (!empty($arr['requiresFile']) && mb_strpos(strval($arr['selector']['EntryId']),'-guideEntry')===FALSE){
                    $hasFile=is_file($this->oc['SourcePot\Datapool\Foundation\Filespace']->selector2file($arr['selector']));
                    if (!$hasFile){$btnFailed='File error';}
                }
                $arr['element-content']=str_replace(' ','&nbsp;',$arr['element-content']);
            } else {
                $btnFailed='Button defintion missing';
            }
            // finalize button
            if (empty($btnFailed)){
                if (strcmp($arr['cmd'],'upload')===0){
                    $fileArr=$arr;
                    $arr['key'][]=$arr['selector']['EntryId'];
                    $arr=$this->oc['SourcePot\Datapool\Foundation\Element']->addNameIdAttr($arr);    
                    unset($fileArr['name']);
                    unset($fileArr['id']);
                    if (isset($fileArr['element-content'])){
                        unset($fileArr['element-content']);
                    }
                    $fileArr['trigger-id']=$arr['id'];
                    $fileArr['tag']='input';
                    $fileArr['type']='file';
                    $fileArr['excontainer']=TRUE;
                    $html.=$this->oc['SourcePot\Datapool\Foundation\Element']->element($fileArr);
                }
                $html.=$this->oc['SourcePot\Datapool\Foundation\Element']->element($arr);
            } else {
                //$html.=$btnFailed;
            }
        } else {
            $this->oc['SourcePot\Datapool\Foundation\Database']->resetStatistic();
            // button command processing
            $formData=$this->oc['SourcePot\Datapool\Foundation\Element']->formProcessing(__CLASS__,__FUNCTION__);
            $selector=$this->oc['SourcePot\Datapool\Tools\MiscTools']->arr2selector($formData['selector']);
            if (isset($formData['cmd']['download']) || isset($formData['cmd']['download all'])){
                $this->oc['SourcePot\Datapool\Foundation\Filespace']->entry2fileDownload($selector);
            } else if (isset($formData['cmd']['upload'])){
                $entry=$this->oc['SourcePot\Datapool\Foundation\Database']->entryById($selector);
                $filesArr=current($formData['files']['upload']??[]);
                if ($entry && $filesArr){
                    $this->oc['SourcePot\Datapool\Foundation\Filespace']->fileUpload2entry($filesArr,$entry);
                }
            } else if (isset($formData['cmd']['delete']) || isset($formData['cmd']['delete all'])){
                $minSelector=$this->oc['SourcePot\Datapool\Tools\MiscTools']->minimalSelector($selector);
                $this->oc['SourcePot\Datapool\Foundation\Database']->deleteEntries($minSelector);
                $selector=$this->oc['SourcePot\Datapool\Tools\MiscTools']->selectorAfterDeletion($selector);
                $this->oc['SourcePot\Datapool\Tools\NetworkTools']->setPageStateBySelector($selector);
            } else if (isset($formData['cmd']['remove'])){
                $entry=$formData['selector'];
                $this->oc['SourcePot\Datapool\Foundation\Database']->removeFileFromEntry($entry);
            } else if (isset($formData['cmd']['select'])){
                $this->oc['SourcePot\Datapool\Tools\NetworkTools']->setPageStateBySelector($selector);
            } else if (isset($formData['cmd']['edit'])){
                $this->oc['SourcePot\Datapool\Tools\NetworkTools']->setEditMode($selector,TRUE);
            } else if (isset($formData['cmd']['show'])){
                $this->oc['SourcePot\Datapool\Tools\NetworkTools']->setEditMode($selector,FALSE);
            } else if (isset($formData['cmd']['export'])){
                $pageTitle=$this->oc['SourcePot\Datapool\Foundation\Backbone']->getSettings('pageTitle');
                $fileName=date('Y-m-d H_i_s').' '.$pageTitle.' '.$selector['Source'].' dump.zip';
                $this->oc['SourcePot\Datapool\Foundation\Filespace']->downloadExportedEntries([$selector],$fileName,FALSE,10000000000);
            } else if (isset($formData['cmd']['archive'])){
                // entryById() returns an empty array if the entry is gone or not readable, nothing must be written then
                if ($entry=$this->oc['SourcePot\Datapool\Foundation\Database']->entryById($selector)){
                    $entry['Expires']=\SourcePot\Datapool\Root::NULL_DATE;
                    $this->oc['SourcePot\Datapool\Foundation\Database']->updateEntry($entry);
                }
            } else if ((isset($formData['cmd']['approve']) || isset($formData['cmd']['decline'])) && $entry=$this->oc['SourcePot\Datapool\Foundation\Database']->entryById($selector)){
                $cmd=key($formData['cmd']);
                $userKey=$this->oc['SourcePot\Datapool\Root']->getCurrentUserEntryId().'_action';
                $entry['Params']['User'][$userKey]=['action'=>$cmd,'timestamp'=>time(),'Source'=>$selector['Source']];
                $entry['Params']['User'][$userKey]['user']=$this->oc['SourcePot\Datapool\Foundation\User']->userAbstract([],1);
                $entry['Params']['User'][$userKey]['user email']=$this->oc['SourcePot\Datapool\Foundation\User']->userAbstract([],7);
                $entry['Params']['User'][$userKey]['user mobile']=$this->oc['SourcePot\Datapool\Foundation\User']->userAbstract([],9);
                $this->oc['SourcePot\Datapool\Foundation\Database']->updateEntry($entry);
            }
            $this->oc['SourcePot\Datapool\Tools\MiscTools']->formData2statisticlog($formData);
        }
        return $html;
    }

    public function deleteBtn(array $arr):string
    {
        $arr['cmd']='delete';
        $html=$this->btn($arr);
        return $html;
    }
    
    public function downloadBtn(array $arr):string
    {
        $arr['cmd']='download';
        $html=$this->btn($arr);
        return $html;
    }

    public function selectBtn(array $arr):string
    {
        $arr['cmd']='select';
        $html=$this->btn($arr);
        return $html;
    }

    public function archiveBtn(array $arr):string
    {
        $arr['cmd']='archive';
        $html=$this->btn($arr);
        return $html;
    }

    public function fileUpload(array $element, array $settings):string
    {
        if (empty($element['callingClass']) || empty($element['callingFunction'])){
            $missingKey=((empty($element['callingFunction']))?'callingFunction':'callingClass');
            throw new \ErrorException('Function "'.__FUNCTION__.' &rarr; '.__CLASS__.'()" called but key "'.$missingKey.'" empty or missing.',0,E_ERROR,__FILE__,__LINE__);   
        }
        // add settings stored in session
        $element['formProcessingArg']=$settings['formProcessingArg']??[];
        $element['formProcessingClass']=$settings['formProcessingClass']??$element['callingClass'];
        $element['formProcessingFunction']=$settings['formProcessingFunction']??$element['callingFunction'];
        // get wrapper style and specific keys
        if (!empty($element['style'])){
            $divStyle=$element['style'];
            unset($element['style']);
        }
        if (!empty($element['element-content'])){
            $elementContent=$element['element-content'];
            unset($element['element-content']);
        }
        $element['class']='file-upload';
        $element['key']=$element['key']??['upload'];
        // compile upload button
        $elementBtn=array_merge(['tag'=>'button','element-content'=>$elementContent??'Upload'],$element);
        $elementBtn['key']=$element['key'];
        $elementBtn=$this->oc['SourcePot\Datapool\Foundation\Element']->addNameIdAttr($elementBtn);
        // compile file input
        $lastKeyIndex=count($element['key'])-1;
        $element['key'][$lastKeyIndex]=$element['key'][$lastKeyIndex].'_';
        $elementFile=array_merge(['tag'=>'input','type'=>'file','multiple'=>TRUE],$element);
        $elementFile['key']=$element['key'];
        $elementFile=$this->oc['SourcePot\Datapool\Foundation\Element']->addNameIdAttr($elementFile);
        $elementFile['trigger-id']=$elementBtn['id'];
        // progress bar
        $elementProgress=['tag'=>'progress','element-content'=>'Progress','value'=>1,'min'=>0,'max'=>100,'class'=>$element['class']];
        $elementProgress['name']=$elementProgress['id']=$elementFile['trigger-id'].'_progress';
        // info field
        $elementInfo=['tag'=>'p','element-content'=>'','class'=>$element['class']];
        $elementInfo['name']=$elementInfo['id']=$elementFile['trigger-id'].'_info';
        // compile html
        $html=$this->oc['SourcePot\Datapool\Foundation\Element']->element($elementFile);
        $html.=$this->oc['SourcePot\Datapool\Foundation\Element']->element($elementBtn);
        $html.=$this->oc['SourcePot\Datapool\Foundation\Element']->element($elementProgress);
        $html.=$this->oc['SourcePot\Datapool\Foundation\Element']->element($elementInfo);
        $html=$this->oc['SourcePot\Datapool\Foundation\Element']->element(['tag'=>'div','element-content'=>$html,'keep-element-content'=>TRUE,'class'=>$element['class'],'style'=>$divStyle??[]]);
        return $html;
    }

    public function app(array $arr):string
    {
        if (empty($arr['html'])){
            return '';
        }
        $arr['icon']=$arr['icon']??'?';
        $arr['style']=$arr['style']??[];
        $arr['class']=$arr['class']??'app';
        $arr['title']=$arr['title']??'';
        $summaryArr=['tag'=>'summary','element-content'=>$arr['icon'],'keep-element-content'=>TRUE,'title'=>$arr['title'],'class'=>$arr['class']];
        $html=$this->oc['SourcePot\Datapool\Foundation\Element']->element($summaryArr);
        $detailsArr=['tag'=>'details','element-content'=>$html.$arr['html'],'keep-element-content'=>TRUE,'class'=>$arr['class'],'style'=>$arr['style']];
        if (isset($arr['open'])){
            $detailsArr['open']=$arr['open'];
        }
        $html=$this->oc['SourcePot\Datapool\Foundation\Element']->element($detailsArr);
        return $html;   
    }
    
    public function emojis(array $arr=[]):array
    {
        if (empty($arr['settings']['target'])){
            throw new \ErrorException('Method '.__FUNCTION__.' called without target setting.',0,E_ERROR,__FILE__,__LINE__);    
        }
        $arr['html']=$arr['html']??'';        
        // get emoji options
        $options=[];
        foreach($this->oc['SourcePot\Datapool\Tools\MiscTools']->emojis as $category=>$categoryArr){
            foreach($categoryArr as $group=>$groupArr){
                $firstEmoji=$this->oc['SourcePot\Datapool\Tools\MiscTools']->code2utf(key($groupArr));
                $options[$category.'||'.$group]=$firstEmoji.' '.$group;
            }
        }
        //
        $callingFunction=$arr['settings']['target'];
        if (!isset($_SESSION[__CLASS__]['settings'][$callingFunction]['Category'])){
            $_SESSION[__CLASS__]['settings'][$callingFunction]['Category']=key($options);
        }
        $arr['formData']=$this->oc['SourcePot\Datapool\Foundation\Element']->formProcessing(__CLASS__,$callingFunction);
        if (!empty($arr['formData']['val'])){
            $_SESSION[__CLASS__]['settings'][$callingFunction]=$arr['formData']['val'];
        }
        // fall back to the first category if the stored one is missing or unknown
        if (!isset($options[$_SESSION[__CLASS__]['settings'][$callingFunction]['Category']??''])){
            $_SESSION[__CLASS__]['settings'][$callingFunction]['Category']=key($options);
        }
        $currentKeys=explode('||',$_SESSION[__CLASS__]['settings'][$callingFunction]['Category']);
        $categorySelectArr=['options'=>$options,'key'=>['Category'],'selected'=>$_SESSION[__CLASS__]['settings'][$callingFunction]['Category'],'callingClass'=>__CLASS__,'callingFunction'=>$callingFunction];
        $html=$this->select($categorySelectArr);
        if (count($currentKeys)>1){
            $tagArr=['tag'=>'a','href'=>'#','class'=>'emoji','target'=>$arr['settings']['target'],'excontainer'=>TRUE];
            foreach($this->oc['SourcePot\Datapool\Tools\MiscTools']->emojis[$currentKeys[0]][$currentKeys[1]] as $code=>$title){
                $tagArr['id']='utf8-'.$code;
                $tagArr['title']=$title;
                $tagArr['element-content']=$this->oc['SourcePot\Datapool\Tools\MiscTools']->code2utf($code);
                $html.=$this->oc['SourcePot\Datapool\Foundation\Element']->element($tagArr);
            }
        }
        $arr['html'].=$this->oc['SourcePot\Datapool\Foundation\Element']->element(['tag'=>'div','element-content'=>$html,'keep-element-content'=>TRUE,'style'=>['padding'=>'10px 15px 0 0']]);
        return $arr;
    }
    
    public function integerEditor(array $arr):string
    {
        $template=['key'=>'Read','integerDef'=>$this->oc['SourcePot\Datapool\Foundation\User']->getUserRoles(),'bitCount'=>16];
        $arr=array_replace_recursive($template,$arr);
        $column=$arr['key'];
        $entry=$this->oc['SourcePot\Datapool\Foundation\Database']->entryById($arr['selector']??[],FALSE);
        if (empty($entry)){
            return '';
        }
        if (empty($this->oc['SourcePot\Datapool\Foundation\Database']->hasColumnAccessRight($column,FALSE)) || empty($this->oc['SourcePot\Datapool\Foundation\Access']->access($entry,'Write',[],FALSE,FALSE))){
            return '';
        }
        $integer=intval($entry[$column]);
        $callingClass=__CLASS__;
        $callingFunction=__FUNCTION__.$column;
        $formData=$this->oc['SourcePot\Datapool\Foundation\Element']->formProcessing($callingClass,$callingFunction);
        $saveRequest=isset($formData['cmd'][$column]['save']);
        $updatedInteger=0;
        $html='<fieldset>';
        $html.='<legend>'.'"'.$column.'" right'.'</legend>';
        for($bitIndex=0;$bitIndex<$arr['bitCount'];$bitIndex++){
            $currentVal=pow(2,$bitIndex);
            if ($saveRequest){
                // get checkboxes from form
                if (empty($formData['val'][$column][$bitIndex])){
                    $checked=FALSE;
                } else {
                    $updatedInteger+=$currentVal;
                    $checked=TRUE;
                }
            } else {
                // get checkboxes from form
                $checked=($currentVal & $integer)!==0;
            }
            $id=hash('sha256',$callingClass.$callingFunction.$bitIndex);
            $htmlBit=$this->oc['SourcePot\Datapool\Foundation\Element']->element(['tag'=>'input','type'=>'checkbox','checked'=>$checked,'id'=>$id,'key'=>[$column,$bitIndex],'callingClass'=>$callingClass,'callingFunction'=>$callingFunction,'title'=>'Bit '.$bitIndex,'excontainer'=>TRUE]);
            $htmlBit.=$this->oc['SourcePot\Datapool\Foundation\Element']->element(['tag'=>'label','for'=>$id,'element-content'=>strval($arr['integerDef'][$bitIndex]['Name']??$bitIndex)]);
            $html.=$this->oc['SourcePot\Datapool\Foundation\Element']->element(['tag'=>'div','element-content'=>$htmlBit,'keep-element-content'=>TRUE,'class'=>'fieldset']);
        }
        $updateBtn=['tag'=>'button','key'=>[$column,'save'],'element-content'=>'Save','style'=>['margin'=>'0','width'=>'100%'],'callingClass'=>$callingClass,'callingFunction'=>$callingFunction];
        $html.=$this->oc['SourcePot\Datapool\Foundation\Element']->element($updateBtn);
        if ($saveRequest){
            $this->oc['SourcePot\Datapool\Foundation\Database']->resetStatistic();
            $entry=$this->oc['SourcePot\Datapool\Tools\MiscTools']->arr2selector($entry);
            $entry=$this->oc['SourcePot\Datapool\Root']->substituteWithPlaceholder($entry);
            $this->oc['SourcePot\Datapool\Foundation\Database']->updateEntries($entry,[$column=>$updatedInteger],FALSE,'Write');
            $statistics=$this->oc['SourcePot\Datapool\Foundation\Database']->getStatistic();
            $context=['key'=>$column,'Source'=>$entry['Source'],'selector'=>'','statistics'=>$this->oc['SourcePot\Datapool\Tools\MiscTools']->statistic2str($statistics)];
            $context['what']=(empty($entry['EntryId']))?'entries':'entry';
            $context['selector'].=(empty($entry['Group']))?'':' | Group='.$entry['Group'];
            $context['selector'].=(empty($entry['Folder']))?'':' | Folder='.$entry['Folder'];
            $context['selector'].=(empty($entry['EntryId']))?'':' | EntryId='.$entry['EntryId'];
            $context['selector']=trim($context['selector'],'| ');
            $this->oc['logger']->log('info','{Source}-{what} selected by "{selector}" {key}-key processed: {statistics}',$context);    
        }
        $html.='</fieldset>';
        return $html;
    }
    
    public function setAccessByte(array $arr):string
    {
        if (!isset($arr['selector'])){
            return 'Selector missing!';
        }
        $arr['key']=($arr['key']??'')?:'Read';
        $html='';
        // a rights value of 0 is valid and must stay editable
        if (empty($arr['selector']['Source']) || empty($arr['selector']['EntryId']) || !isset($arr['selector'][$arr['key']])){
            $html.=$this->oc['SourcePot\Datapool\Foundation\Element']->element(['tag'=>'p','element-content'=>'Required keys missing.']);
        } else {
            $editorHtml=$this->integerEditor($arr);
            if ($arr['key']==='Privileges' && !empty($editorHtml)){
                $html.=$this->oc['SourcePot\Datapool\Foundation\Element']->element(['tag'=>'p','style'=>['clear'=>'both','color'=>'var(--redH)'],'keep-element-content'=>TRUE,'element-content'=>self::SET_ACCESS_BYTE_INFO]);
            }
            $html.=$editorHtml;
        }
        return $html;
    }

    public function selectClassesImplementingInterface(array $arr):string
    {
        if (empty($arr['selector']) || empty($arr['interface'])){
            return 'Selector or interface arg empty...';
        }
        $key=array_pop($arr['key']);
        $formData=$this->oc['SourcePot\Datapool\Foundation\Element']->formProcessing($arr['callingClass'],$arr['callingFunction']);
        $saveRequest=isset($formData['cmd'][$key]['save']);
        $html='<fieldset>';
        $html.='<legend>'.'"'.$arr['interface'].'"'.'</legend>';
        foreach($this->oc['SourcePot\Datapool\Root']->getImplementedInterfaces($arr['interface']) as $class){
            if ($saveRequest){
                if (empty($formData['val']['Content'][$key][$class])){
                    $arr['selector']['Content'][$key][$class]=NULL;
                } else {
                    $arr['selector']['Content'][$key][$class]=$class;
                }
            }
            $checked=!empty($arr['selector']['Content'][$key][$class]);
            $id=hash('sha256',$arr['callingClass'].$arr['callingFunction'].$class);
            $htmlClass=$this->oc['SourcePot\Datapool\Foundation\Element']->element(['tag'=>'input','type'=>'checkbox','checked'=>$checked,'id'=>$id,'key'=>['Content',$key,$class],'callingClass'=>$arr['callingClass'],'callingFunction'=>$arr['callingFunction'],'title'=>'','excontainer'=>TRUE]);
            $htmlClass.=$this->oc['SourcePot\Datapool\Foundation\Element']->element(['tag'=>'label','for'=>$id,'element-content'=>$class]);
            $html.=$this->oc['SourcePot\Datapool\Foundation\Element']->element(['tag'=>'div','element-content'=>$htmlClass,'keep-element-content'=>TRUE,'class'=>'fieldset']);
        }
        if (!empty($arr['element-content'])){
            $html.=$this->oc['SourcePot\Datapool\Foundation\Element']->element(['tag'=>'p','element-content'=>$arr['element-content'],'keep-element-content'=>TRUE,'style'=>['font-weight'=>'bold','margin'=>'0.5rem','color'=>'var(--redH)']]);
        }
        $html.=$this->oc['SourcePot\Datapool\Foundation\Element']->element(['tag'=>'button','key'=>[$key,'save'],'element-content'=>'Save','style'=>['margin'=>'0','width'=>'100%'],'callingClass'=>$arr['callingClass'],'callingFunction'=>$arr['callingFunction']]);
        $html.='</fieldset>';
        if ($saveRequest){
            // System call, so users can save their own setting even without Write access to their user entry.
            // Therefore only the user the entry belongs to or a user with Write access may save.
            $isOwnUserEntry=($arr['selector']['Source']??'')===$this->oc['SourcePot\Datapool\Foundation\User']->getEntryTable() && ($arr['selector']['EntryId']??'')===$this->oc['SourcePot\Datapool\Root']->getCurrentUserEntryId();
            if ($isOwnUserEntry || $this->oc['SourcePot\Datapool\Foundation\Access']->access($arr['selector'],'Write')){
                $this->oc['SourcePot\Datapool\Foundation\Database']->updateEntry($arr['selector'],TRUE);
            } else {
                $this->oc['logger']->log('warning','{class}&rarr;{function}(): save rejected, no write access',['class'=>__CLASS__,'function'=>__FUNCTION__]);
            }
        }
        return $html;
    }

    public function entryControls(array $arr):string
    {
        $tableStyle=['clear'=>'none','margin'=>'0','min-width'=>'200px'];
        $entry=$this->oc['SourcePot\Datapool\Foundation\Database']->entryById($arr['selector']??[],FALSE);
        if (empty($entry)){
            return '';
        }
        // check if a canvas element is selected and it's processor
        $selectedCanvasElement=$this->oc['SourcePot\Datapool\Tools\NetworkTools']->getPageStateByKey('SourcePot\Datapool\Foundation\DataExplorer','selectedCanvasElement');
        $hasCheckEntriesProcessor=(($selectedCanvasElement['Content']['Widgets']['Processor']??'')==='SourcePot\\checkentries\\checkentries');
        // create template
        $template=[
            'callingClass'=>__CLASS__,
            'callingFunction'=>__FUNCTION__,
            'hideHeader'=>TRUE,
            'hideKeys'=>TRUE,
            'previewStyle'=>[
                'max-width'=>self::MAX_PREV_WIDTH,
                'max-height'=>self::MAX_PREV_HEIGHT
            ],
            'settings'=>[
                'hideApprove'=>($hasCheckEntriesProcessor?FALSE:TRUE),
                'hideDecline'=>($hasCheckEntriesProcessor?FALSE:TRUE),
                'hideSelect'=>FALSE,
                'hideRemove'=>FALSE,
                'hideDelete'=>FALSE,
                'hideDownload'=>FALSE,
                'hideUpload'=>FALSE,
                'hideArchive'=>TRUE,
            ],
        ];
        $arr=array_replace_recursive($template,$arr);
        // create preview
        $matrix=['Preview'=>['Value'=>''],'Btns'=>['Value'=>'']];
        if (empty($arr['hidePreview'])){
            $previewArr=$arr;
            $previewArr['settings']['style']=$arr['previewStyle'];
            $previewArr=$this->oc['SourcePot\Datapool\Tools\MediaTools']->getPreview($previewArr);
            $matrix['Preview']['Value'].=$previewArr['html'];
        }
        // detected user action
        $tableTitle=$entry['Name'];
        $userAction='none';
        $userKey=$this->oc['SourcePot\Datapool\Root']->getCurrentUserEntryId().'_action';
        if (isset($entry['Params']['User'][$userKey])){
            $userAction=$entry['Params']['User'][$userKey]['action'];
            $tableTitle='Your decision for the entry: '.$userAction;
        }
        if ($userAction==='approve'){
            $tableStyle=array_merge($tableStyle,self::APPROVE_STYLE);
        } else if ($userAction==='decline'){
            $tableStyle=array_merge($tableStyle,self::DECLINE_STYLE);
        }
        // create buttons that are not hidden
        foreach($arr['settings'] as $key=>$value){
            if (strpos($key,'hide')!==0){
                continue;
            }
            $cmd=strtolower(str_replace('hide','',$key));
            if ($cmd==='archive' && ($entry['Expires']??\SourcePot\Datapool\Root::NULL_DATE)!==\SourcePot\Datapool\Root::NULL_DATE){
                $value=FALSE;
            }
            if ($value===FALSE && $userAction!==$cmd){
                $arr['excontainer']=TRUE;
                $arr['cmd']=$cmd;
                $matrix['Btns']['Value'].=$this->btn($arr);
            }
        }
        // finalize
        $matrix['Btns']['Value']=$this->oc['SourcePot\Datapool\Foundation\Element']->element(['tag'=>'div','element-content'=>$matrix['Btns']['Value'],'keep-element-content'=>TRUE,'style'=>['width'=>'max-content']]);
        $html=$this->table(['matrix'=>$matrix,'hideHeader'=>$arr['hideHeader'],'hideKeys'=>$arr['hideKeys'],'caption'=>FALSE,'keep-element-content'=>TRUE,'title'=>$tableTitle,'style'=>$tableStyle,'class'=>'matrix']);
        return $html;
    }
    
    public function entry2row(array $arr,bool $isSystemCall=FALSE):array|string
    {
        $arr['returnRow']=TRUE;
        return $this->entryListEditor($arr,$isSystemCall);
    }

    public function entryListEditor(array $arr,bool $isSystemCall=TRUE):string|array
    {
        $arr['returnRow']=!empty($arr['returnRow']);
        if (!isset($arr['contentStructure']) || empty($arr['callingClass']) || empty($arr['callingFunction']) || empty($arr['selector']['Source']) || empty($arr['selector']['EntryId'])){
            $this->oc['logger']->log('error','Method "{class} &rarr; {function}()" called with one of the following being empty: contentStructure, callingClass="{callingClass}", callingFunction="{callingFunction}", arr[selector][Source]="{Source}" and/or arr[selector][EntryId]="{EntryId}"',['class'=>__CLASS__,'function'=>__FUNCTION__,'callingClass'=>$arr['callingClass']??'','callingFunction'=>$arr['callingFunction']??'','Source'=>$arr['selector']['Source']??'','EntryId'=>$arr['selector']['EntryId']??'']);
            return ['error'=>'Empty argument detected, check log'];
        }
        // initialization
        $arr['caption']=(empty($arr['caption']))?'CAPTION MISSING':$arr['caption'];
        $arr['caption'].=$this->oc['SourcePot\Datapool\Foundation\Element']->element(['tag'=>'span','element-content'=>' ('.$arr['selector']['EntryId'].')','style'=>['font-size'=>'0.6rem']]);
        $arr['maxRowCount']=($arr['returnRow'])?1:(($arr['maxRowCount']??self::MAX_ROW_COUNT)?:self::MAX_ROW_COUNT);
        $this->oc['SourcePot\Datapool\Foundation\Database']->buildOrderedList($arr['selector'],['singleEntry'=>$arr['returnRow']]);
        // command processing
        $movedEntryId='';
        $formData=$this->oc['SourcePot\Datapool\Foundation\Element']->formProcessing($arr['callingClass'],$arr['callingFunction']);
        if (isset($formData['cmd']['reloadBtnArr'])){
            // form reload
        } else if (!empty($formData['cmd'])){
            $selector=['Source'=>$arr['selector']['Source']];
            $selector['EntryId']=key(current($formData['cmd']));
            if (isset($formData['cmd']['save'])){
                $entry=array_merge($arr['selector'],$selector,$formData['val'][$selector['EntryId']]??[]);
                $files=$this->oc['SourcePot\Datapool\Tools\MiscTools']->arr2flat($formData['files'][$selector['EntryId']]??[]);
                $files=$this->oc['SourcePot\Datapool\Tools\MiscTools']->flatArrLeaves($files);
                // upload error 0 means success; "?:" would turn the 0 into 1, so no file was ever accepted
                if (intval($files['error']??UPLOAD_ERR_NO_FILE)===UPLOAD_ERR_OK && intval($files['size']??0)>0){
                    $entry=$this->oc['SourcePot\Datapool\Foundation\Filespace']->fileUpload2entry($files,$entry);
                } else {
                    $this->oc['SourcePot\Datapool\Foundation\Database']->updateEntry($entry,$isSystemCall);
                }
            } else if (isset($formData['cmd']['delete'])){
                $movedEntryId=$this->oc['SourcePot\Datapool\Foundation\Database']->buildOrderedList($selector,['removeEntryId'=>$selector['EntryId']]);
            } else if (isset($formData['cmd']['add'])){
                $endIndex=$this->oc['SourcePot\Datapool\Foundation\Database']->getOrderedListIndexFromEntryId($selector['EntryId']);
                $newEntry=$arr['selector'];
                $newEntry['EntryId']=$this->oc['SourcePot\Datapool\Foundation\Database']->addOrderedListIndexToEntryId($selector['EntryId'],$endIndex+1);
                $this->oc['SourcePot\Datapool\Foundation\Database']->insertEntry($newEntry);
            } else if (isset($formData['cmd']['moveUp'])){
                $movedEntryId=$this->oc['SourcePot\Datapool\Foundation\Database']->buildOrderedList($selector,['moveUpEntryId'=>$selector['EntryId']]);
            } else if (isset($formData['cmd']['moveDown'])){
                $movedEntryId=$this->oc['SourcePot\Datapool\Foundation\Database']->buildOrderedList($selector,['moveDownEntryId'=>$selector['EntryId']]);
            }
        }
        // html creation
        $addBtn='';
        $noWriteAccess=FALSE;
        $matrix=$csvMatrix=$emptyRow=[];
        $endIndex=1;
        $selector=['Source'=>$arr['selector']['Source']];
        $selector['EntryId']='%'.$arr['selector']['EntryId'];
        foreach($this->oc['SourcePot\Datapool\Foundation\Database']->entryIterator($selector,$isSystemCall,'Read','EntryId',TRUE) as $entry){
            $noWriteAccess=empty($this->oc['SourcePot\Datapool\Foundation\Access']->access($entry,'Write'));
            $endIndex=$entry['rowCount'];
            $entryIdComps=$this->oc['SourcePot\Datapool\Foundation\Database']->orderedListComps($entry['EntryId']);
            $currentIndex=intval($entryIdComps[0]);
            $rowIndex=$entryIdComps[0];
            foreach($arr['contentStructure'] as $contentKey=>$elementArr){
                $classWithNamespace=(empty($elementArr['classWithNamespace']))?__CLASS__:$elementArr['classWithNamespace'];
                $method=(empty($elementArr['method']))?'method-arg-missing':$elementArr['method'];
                $emptyRow[$contentKey]='';
                if (method_exists($classWithNamespace,$method)){
                    // if classWithNamespace::method() exists
                    if (isset($entry['Content'][$contentKey])){
                        if (isset($elementArr['element-content'])){
                            $elementArr['element-content']=$entry['Content'][$contentKey];
                        } else {
                            $elementArr['value']=$entry['Content'][$contentKey];
                        }
                    }
                    $elementArr['callingClass']=$arr['callingClass'];
                    $elementArr['callingFunction']=$arr['callingFunction'];
                    $elementArr['key']=[$entry['EntryId'],'Content',$contentKey];
                    if (isset($arr['canvasCallingClass'])){
                        $elementArr['canvasCallingClass']=$arr['canvasCallingClass'];
                    }
                    $elementArr['selector']=$entry;
                    $matrix[$rowIndex][$contentKey]=$this->oc[$classWithNamespace]->$method($elementArr);
                    if (isset($elementArr['type']) && isset($elementArr['value'])){
                        if (strcmp($elementArr['type'],'hidden')===0){
                            $matrix[$rowIndex][$contentKey].=$elementArr['value'];
                        }
                    }
                    $csvMatrix[$entry['EntryId']][$contentKey]=$elementArr['value']??$elementArr['element-content']??'';
                } else {
                    // if classWithNamespace::method() does not exists
                    $matrix[$rowIndex][$contentKey]=$this->traceHtml('Not found: '.$classWithNamespace.'::'.$method.'(arr)');
                }
            } // end of loop through content structure
            if (!isset($matrix[$rowIndex])){
                continue;
            }
            $matrix[$rowIndex]=array_merge($matrix[$rowIndex],[' '=>'','  '=>'','   '=>'','    '=>'',]);
            $emptyRow+=[' '=>'','  '=>'','   '=>'','    '=>'',];
            // add buttons
            $btnArr=array_merge($arr,self::BUTTONS['save'],['excontainer'=>FALSE,'tdStyle'=>['padding'=>0]]);
            $btnArr['key'][]=$entry['EntryId'];
            $matrix[$rowIndex][' ']=$btnArr;
            if (!$arr['returnRow']){
                $btnArr=array_merge($arr,self::BUTTONS['delete'],['excontainer'=>FALSE,'tdStyle'=>['padding'=>0]]);
                $btnArr['key'][]=$entry['EntryId'];
                $matrix[$rowIndex]['  ']=$btnArr;
            }
            if ($endIndex<$arr['maxRowCount'] && $currentIndex===$endIndex){
                $btnArr=array_merge($arr,self::BUTTONS['add'],['excontainer'=>FALSE,'tdStyle'=>['padding'=>0]]);
                $btnArr['key'][]=$entry['EntryId'];
                $addBtn=$btnArr;
            }
            if (!$arr['returnRow']){
                foreach(['   '=>['moveDown',['padding'=>'0 0 0 5px']],'    '=>['moveUp',['padding'=>0]]] as $column=>[$cmd,$tdStyle]){
                    $btnArr=array_merge($arr,self::BUTTONS[$cmd],['excontainer'=>FALSE,'tdStyle'=>$tdStyle]);
                    $btnArr['key'][]=$entry['EntryId'];
                    if (strcmp($entry['EntryId'],$movedEntryId)===0){
                        $btnArr['class']='blue';
                    }
                    $matrix[$rowIndex][$column]=$btnArr;
                }
            }
            if ($entry['rowCount']<2){
                $matrix[$rowIndex]['   ']=$matrix[$rowIndex]['    ']='';
            }
            if (empty($entry['Content'])){
                $matrix[$rowIndex]['trStyle']['background-color']='var(--blue)';
            }
        } // end of loop through list entries
        $matrix['']=array_merge($emptyRow,[' '=>$addBtn,'    '=>$this->oc['SourcePot\Datapool\Tools\XLStools']->matrix2spreadsheetDownload($csvMatrix)]);
        // write protection
        if ($noWriteAccess){$matrix=[];}
        // prepare return values
        if ($arr['returnRow']){
            return (empty(current($matrix)))?['value'=>'']:current($matrix);
        } else {
            return $this->table(['matrix'=>$matrix,'style'=>'clear:left;','hideHeader'=>FALSE,'hideKeys'=>FALSE,'keep-element-content'=>TRUE,'caption'=>$arr['caption']]);
        }
    }

    public function selector2string(array $selector=[]):string
    {
        $template=['Source','Group','Folder','Name'];
        if (empty($selector['Name']) && !empty($selector['EntryId'])){
            $selector=$this->oc['SourcePot\Datapool\Foundation\Database']->entryById($selector);
        }
        $result=[];
        foreach($template as $key){
            if (!isset($selector[$key])){break;}
            if ($selector[$key]===FALSE){break;}
            $result[$key]=strval($selector[$key]);
        }
        return implode(' &rarr; ',$result);
    }

    public function value2tableCellContent($html,array $arr=[])
    {
        $arr['tag']='p';
        $arr['class']='td-content-wrapper';
        $arr['keep-element-content']=FALSE; // if FALSE -> htmlspecialchars($arr['element-content'], ENT_QUOTES, 'UTF-8')
        if (is_bool($html)){
            $arr['value']=$html;
            return $this->oc['SourcePot\Datapool\Tools\MiscTools']->bool2html($arr);
        } else if (is_object($html)){
            $arr['element-content']=get_class($html);
        } else if (is_array($html)){
            $matrix=$this->oc['SourcePot\Datapool\Tools\MiscTools']->arr2matrix($html);
            return $this->table(['matrix'=>$matrix,'hideKeys'=>TRUE,'hideHeader'=>TRUE,'keep-element-content'=>TRUE,'class'=>'matrix']);
        } else {
            $arr['element-content']=strval($html);
        }
        return $this->oc['SourcePot\Datapool\Foundation\Element']->element($arr);
    }
    
    public function loadEntry(array $arr):string
    {
        if (empty($arr['selector'])){
            return '';
        }
        // The selector is untrusted request data: keep the entry reference only, so that the entry is always loaded with the user's Read rights
        $arr['selector']=['Source'=>$arr['selector']['Source']??'','EntryId'=>$arr['selector']['EntryId']??''];
        if (empty($arr['excontainer'])){
            // called through js.php, the request may lack any of these keys
            $settingsTemplate=['method'=>'presentEntry','classWithNamespace'=>'SourcePot\Datapool\Tools\HTMLbuilder'];
            $arr['settings']=array_merge(is_array($arr['settings']??NULL)?$arr['settings']:[],$settingsTemplate);
            $wrapperSetting=['class'=>($arr['class']??'')?:'','style'=>$arr['style']??[]];
            return $this->oc['SourcePot\Datapool\Foundation\Container']->container('Present entry '.($arr['settings']['presentEntry']??'').' '.($arr['selector']['EntryId']??''),'generic',$arr['selector'],$arr['settings'],$wrapperSetting);
        } else {
            $arr['selector']=$this->oc['SourcePot\Datapool\Foundation\Database']->entryById($arr['selector']);
            $arr=$this->oc['SourcePot\Datapool\Tools\MediaTools']->getPreview($arr);
            return $arr['html'];
        }
    }        
    
    public function presentEntry(array $presentArr):array|string
    {
        $html='';
        if (!empty($presentArr['selector']['EntryId']) && empty($presentArr['selector']['Params'])){
            $entry=$this->oc['SourcePot\Datapool\Foundation\Database']->entryById($presentArr['selector'],FALSE);
            if ($entry){
                $presentArr['selector']=$entry;
            }
        }
        $presentArr=$this->mapContainer2presentArr($presentArr);
        $selector=$this->getPresentationSelector($presentArr);
        foreach($this->oc['SourcePot\Datapool\Foundation\Database']->entryIterator($selector,TRUE,'Read','EntryId') as $setting){
            if (empty($setting['Content']['Entry key'])){
                $this->oc['logger']->log('error','Entry presentation setting is empty Folder="{Folder}", Name="{Name}"',$setting);
                continue;
            }
            $presentArr['style']=$presentArr['settings']['style']=$this->oc['SourcePot\Datapool\Tools\MiscTools']->style2arr($setting['Content']['Style']??'');
            $presentArr['class']=($setting['Content']['Style class']??'')?:FALSE;
            $cntrArr=explode('|',$setting['Content']['Entry key']);
            if (count($cntrArr)===1){
                // Simple value or array presentation
                $showKey=boolval(intval($setting['Content']['Show key']??0));
                $key=$setting['Content']['Entry key'];
                $presentationValue=$presentArr['selector'][$key]??'';
                if (is_array($presentationValue)){
                    $flatEntryPart=$this->oc['SourcePot\Datapool\Tools\MiscTools']->arr2flat($presentationValue);
                    foreach($flatEntryPart as $flatKey=>$flatValue){
                        if (strpos($flatKey,$setting['Content']['Key filter']??'')===FALSE && !empty($setting['Content']['Key filter'])){
                            // remove value-key if filter is set but filter constrain not met 
                            unset($flatEntryPart[$flatKey]);
                        }
                    }
                    if (count($flatEntryPart)==1){
                        $key.=\SourcePot\Datapool\Root::ONEDIMSEPARATOR.key($flatEntryPart);
                        $presentationValue=current($flatEntryPart);
                    } else {
                        $presentationValue=$this->oc['SourcePot\Datapool\Tools\MiscTools']->flat2arr($flatEntryPart);
                    }
                }
                if (is_array($presentationValue)){
                    $element=$this->oc['SourcePot\Datapool\Tools\MiscTools']->flatArrLeaves($flatEntryPart);
                    if (isset($element['tag']) && isset($element['element-content'])){
                        // present element
                        $presentationValue=$this->oc['SourcePot\Datapool\Foundation\Element']->element($element);
                        $presentHtml=$this->oc['SourcePot\Datapool\Foundation\Element']->element(['tag'=>'div','element-content'=>$presentationValue,'keep-element-content'=>TRUE,'style'=>$presentArr['style'],'class'=>$presentArr['class']]);
                    } else {
                        // present as table
                        $matrix=$this->oc['SourcePot\Datapool\Tools\MiscTools']->arr2matrix($presentationValue);
                        $presentHtml=$this->table(['matrix'=>$matrix,'hideHeader'=>TRUE,'hideKeys'=>TRUE,'keep-element-content'=>TRUE,'caption'=>(($showKey)?$key:''),'style'=>$presentArr['style'],'class'=>$presentArr['class']]);
                    }
                } else {
                    // present as div
                    $presentationValue=strip_tags((string)$presentationValue);  // prevent XSS attacks
                    if ($key==='Date'){
                        try {
                            $userTimezone=\SourcePot\Datapool\Root::getUserTimezone();
                            $date=new \DateTime($presentationValue, new \DateTimeZone(\SourcePot\Datapool\Root::DB_TIMEZONE));
                            $date->setTimezone(new \DateTimeZone($userTimezone));
                            $presentationValue=$date->format('Y-m-d H:i:s').' ('.$userTimezone.')';
                        } catch (\Exception $e) {
                            $this->oc['logger']->log('warning','{class}&rarr;{function}(): Value "{val}" failed with: "{msg}"',['class'=>__CLASS__,'function'=>__FUNCTION__,'val'=>$presentationValue,'msg'=>$e->getMessage()]);
                        }
                    }
                    if ($showKey){
                        $key=$this->oc['SourcePot\Datapool\Tools\MiscTools']->flatKey2label($key);
                        $presentationValue='<b>'.$key.': </b>'.$presentationValue;
                    }
                    $presentHtml=$this->oc['SourcePot\Datapool\Foundation\Element']->element(['tag'=>'div','element-content'=>$presentationValue,'keep-element-content'=>TRUE,'style'=>$presentArr['style'],'class'=>$presentArr['class']]);
                }
                $html.=$presentHtml;
            } else {
                // App presentation
                $callingClass=array_shift($cntrArr);
                $callingFunction=array_shift($cntrArr);
                $wrapper=array_shift($cntrArr);
                if (empty($wrapper)){
                    $appArr=$this->oc[$callingClass]->$callingFunction($presentArr);
                } else if ($wrapper=='container'){
                    $appArr=$this->oc['SourcePot\Datapool\Foundation\Container']->container('Present entry '.$setting['EntryId'],'generic',$presentArr['selector'],['method'=>$callingFunction,'classWithNamespace'=>$callingClass,'presentEntrySelector'=>$selector],[]);    
                } else {
                    $appArr='UNKNOWN wrapper: '.$wrapper.' for '.$callingClass.'::'.$callingFunction;
                }
                $html.=(is_array($appArr))?$appArr['html']:$appArr;
            }
        }
        if (empty($setting['rowCount']??0)){
            $this->oc['logger']->log('error','Entry presentation setting missing for "{selectorFolder}"',['selectorFolder'=>$selector['Folder']]);
        }
        if (isset($presentArr['containerId'])){
            $presentArr['html']=$html;
            $presentArr['wrapperSettings']['hideReloadBtn']=TRUE;
            return $presentArr;
        } else {
            return $html;
        }
    }
    
    private function getPresentationSelector(array $presentArr):array
    {
        if (!empty($presentArr['settings']['presentEntry'])){
            $presentArr['callingFunction'].='|'.$presentArr['settings']['presentEntry'];
        } else if (!empty($presentArr['selector']['function'])){
            $presentArr['callingFunction'].='|'.$presentArr['selector']['function'];
        }
        $selector=['Source'=>$this->oc['SourcePot\Datapool\AdminApps\Settings']->getEntryTable(),'Group'=>'Presentation'];
        $selector['Folder']=$presentArr['callingClass'].'::'.$presentArr['callingFunction'];
        $this->oc['SourcePot\Datapool\Foundation\Explorer']->getGuideEntry($selector);
        $selector['Name']='Setting';
        return $selector;
    }
    
    private function mapContainer2presentArr(array $presentArr):array
    {
        if (strcmp($presentArr['callingClass']??'','SourcePot\\Datapool\\Foundation\\Container')===0){
            $presentArr['callingClass']=$this->oc['SourcePot\Datapool\Root']->source2class($presentArr['selector']['Source']);
            $presentArr['callingFunction']=$presentArr['settings']['method']??$presentArr['callingFunction'];
        }
        return $presentArr;
    }
    
    public function getPresentationSettingHtml(array $arr):array
    {
        if (empty($arr['selector']['Folder'])){
            return ['html'=>'Please select the presentation setting, provide the Folder...'];
        }
        $callingClassFunction=explode('::',$arr['selector']['Folder']);
        $entryKeyOptions=self::APP_OPTIONS;
        if (isset($this->oc[$callingClassFunction[0]])){
            $entryTemplate=$this->oc[$callingClassFunction[0]]->getEntryTemplate();
            foreach($entryTemplate as $column=>$columnInfo){
                $entryKeyOptions[$column]=$column;
            }
        }
        $styleClassOptions=$this->getStyleClassOptions($arr);
        $contentStructure=[
            'Entry key'=>['method'=>'select','excontainer'=>TRUE,'value'=>'Name','options'=>$entryKeyOptions,'keep-element-content'=>TRUE],
            'Key filter'=>['method'=>'element','tag'=>'input','type'=>'text','excontainer'=>TRUE],
            'Style class'=>['method'=>'select','excontainer'=>TRUE,'value'=>'','options'=>$styleClassOptions,'keep-element-content'=>TRUE],
            'Style'=>['method'=>'element','tag'=>'input','type'=>'text','excontainer'=>TRUE],
            'Show key'=>['method'=>'select','excontainer'=>TRUE,'value'=>0,'options'=>['No','Yes']],
        ];
        $arr['contentStructure']=$contentStructure;
        $arr['caption']=$arr['selector']['Folder'];
        $arr['selector']['Name']='Setting';
        $arr['selector']=$this->oc['SourcePot\Datapool\Tools\MiscTools']->addEntryId($arr['selector'],['Source','Group','Folder','Name'],'0','',FALSE);
        $arr['html']=$this->entryListEditor($arr);
        $arr['html'].=$this->arr2html(self::PRESENTATION_SETTINGS_INFO);
        return $arr;
    }
    
    private function getStyleClassOptions(array $arr):array
    {
        $entryPresentationCss=$GLOBALS['dirs']['media'].'/ep.css';
        $entryPresentationCss=file_get_contents($entryPresentationCss)?:'';
        preg_match_all('/(\.)([a-z0-9\-]+)([\{\,\:]+)/',$entryPresentationCss,$matches);
        $options=[''=>'-'];
        foreach($matches[2] as $class){
            $options[$class]=$class;
        }
        return $options;
    }

}
?>
