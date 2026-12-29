<?php
/*
* This file is part of the Datapool CMS package.
* @package Datapool
* @author Carsten Wallenhauer <admin@datapool.info>
* @copyright 2023 to today Carsten Wallenhauer
* @license https://www.gnu.org/licenses/agpl-3.0.html AGPL-v3
*/
declare(strict_types=1);

namespace SourcePot\Datapool\Processing;

class MergeEntries implements \SourcePot\Datapool\Interfaces\Processor{

    private $oc=[];

    private const INFO_MATRIX=[
        'Headline'=>['Value'=>'<b>This processor merges entries into one or multiple target entries.</b>'],
        'Description'=>['Value'=>'The target entry count depends on the entry[Name] count, i.e. the value "Assign this to the target entry[Name]" should be selected accordingly.<br/>All results mapped to "Target Column &rarr; Target key" and calculated based on the "Intra entry merging rules" will only be present in the final target entry,<br/>if "Target Column &rarr; Target key" is mapped to "Inter entry merging rules" &#8680; "Target Column &rarr; Target key".'],
    ];
    
    private const CONTENT_STRUCTURE_PARAMS=[
        'New entry name'=>['method'=>'element','tag'=>'input','type'=>'text','placeholder'=>'New entry name','excontainer'=>TRUE],
        'Grouping column'=>['method'=>'keySelect','excontainer'=>TRUE,'value'=>'Folder','title'=>'Entries with the same value in this column will be merged into one target entry. The group value will be mapped to target entry[Name].'],
        'Target'=>['method'=>'canvasElementSelect','excontainer'=>TRUE],
        'Keep source entries'=>['method'=>'select','excontainer'=>TRUE,'value'=>1,'options'=>[0=>'No, move entries',1=>'Yes, copy entries']],
    ];
        
    private const CONTENT_STRUCTURE_INTRA_ENTRY_RULES=[
        'Select value by key to be merged'=>['method'=>'keySelect','excontainer'=>TRUE,'value'=>'Name','addParentKeys'=>TRUE,'addColumns'=>[]],
        'Target column'=>['method'=>'keySelect','excontainer'=>TRUE,'value'=>'Content','standardColumsOnly'=>TRUE,'addColumns'=>['Write to file'=>'Write to file']],
        'Target key'=>['method'=>'element','tag'=>'input','type'=>'text','excontainer'=>TRUE],
        'Combine'=>['method'=>'select','excontainer'=>TRUE,'value'=>'','options'=>\SourcePot\Datapool\Foundation\Computations::COMBINE_OPTIONS,'title'=>"Controls the resulting value, fIf the target already exsists."],
        'To data type'=>['method'=>'select','excontainer'=>TRUE,'value'=>'string','options'=>\SourcePot\Datapool\Foundation\Computations::DATA_TYPES,'keep-element-content'=>TRUE],
    ];
    
    private const CONTENT_STRUCTURE_INTER_ENTRY_RULES=[
        'Select value by key to be merged'=>['method'=>'keySelect','excontainer'=>TRUE,'value'=>'Name','addParentKeys'=>FALSE,'addColumns'=>[]],
        'Target column'=>['method'=>'keySelect','excontainer'=>TRUE,'value'=>'Content','standardColumsOnly'=>TRUE,'addColumns'=>['Write to file'=>'Write to file']],
        'Target key'=>['method'=>'element','tag'=>'input','type'=>'text','excontainer'=>TRUE],
        'Combine'=>['method'=>'select','excontainer'=>TRUE,'value'=>'','options'=>\SourcePot\Datapool\Foundation\Computations::COMBINE_OPTIONS,'title'=>"Controls the resulting value, fIf the target already exsists."],
        'To data type'=>['method'=>'select','excontainer'=>TRUE,'value'=>'string','options'=>\SourcePot\Datapool\Foundation\Computations::DATA_TYPES,'keep-element-content'=>TRUE],
    ];
        
    private const CONTENT_STRUCTURE_MAPPING=[
        'Select value by key'=>['method'=>'keySelect','excontainer'=>TRUE,'value'=>'useValue','addSourceValueColumn'=>TRUE],
        '... or constant'=>['method'=>'element','tag'=>'input','type'=>'text','excontainer'=>TRUE],
        'Target data type'=>['method'=>'select','excontainer'=>TRUE,'value'=>'string','options'=>\SourcePot\Datapool\Foundation\Computations::DATA_TYPES,'keep-element-content'=>TRUE],
        'Target column'=>['method'=>'keySelect','excontainer'=>TRUE,'value'=>'Content','standardColumsOnly'=>TRUE,'addColumns'=>['Write to file'=>'Write to file']],
        'Target key'=>['method'=>'element','tag'=>'input','type'=>'text','excontainer'=>TRUE],
        'Combine'=>['method'=>'select','excontainer'=>TRUE,'value'=>'','options'=>\SourcePot\Datapool\Foundation\Computations::COMBINE_OPTIONS,'title'=>"Controls the resulting value, fIf the target already exsists."],
    ];
    
    private $entryTable='';
    private $entryTemplate=[];
    private $caches=[];
    private $sourceEntryIds=[];
    
    public function __construct(array $oc)
    {
        $this->oc=$oc;
        $table=str_replace(__NAMESPACE__,'',__CLASS__);
        $this->entryTable=mb_strtolower(trim($table,'\\'));
    }

    Public function loadOc(array $oc):void
    {
        $this->oc=$oc;
    }

    public function init()
    {
        $this->entryTemplate=$this->oc['SourcePot\Datapool\Foundation\Database']->getEntryTemplateCreateTable($this->entryTable,__CLASS__);
    }

    public function getEntryTable():string
    {
        return $this->entryTable;
    }

    public function getEntryTemplate(){
        return $this->entryTemplate;
    }

    /**
     * This method is the interface of this data processing class
     *
     * @param array $callingElementSelector Is the selector for the canvas element which called the method 
     * @param string $action Selects the requested process to be run  
     *
     * @return string|bool Return the html-string or TRUE callingElement does not exist
     */
    public function dataProcessor(array $callingElementSelector=[],string $action='info'){
        $callingElement=$this->oc['SourcePot\Datapool\Foundation\Database']->entryById($callingElementSelector,TRUE);
        if (empty($callingElement)){
            return TRUE;
        } else {
            return match($action){
                'run'=>$this->runMergeEntries($callingElement,$testRunOnly=FALSE),
                'test'=>$this->runMergeEntries($callingElement,$testRunOnly=TRUE),
                'widget'=>$this->getMergeEntriesWidget($callingElement),
                'settings'=>$this->getMergeEntriesSettings($callingElement),
                'info'=>$this->getMergeEntriesInfo($callingElement),
            };
        }
    }

    private function getMergeEntriesWidget($callingElement){
        return $this->oc['SourcePot\Datapool\Foundation\Container']->container('Get merge entries widget','generic',$callingElement,['method'=>'getMergeEntriesWidgetHtml','classWithNamespace'=>__CLASS__],[]);
    }
    
     private function getMergeEntriesInfo($callingElement){
        $html=$this->oc['SourcePot\Datapool\Tools\HTMLbuilder']->table(['matrix'=>self::INFO_MATRIX,'hideHeader'=>TRUE,'hideKeys'=>TRUE,'keep-element-content'=>TRUE,'caption'=>'Info']);
        $html=$this->oc['SourcePot\Datapool\Tools\HTMLbuilder']->app(['html'=>$html,'icon'=>'Info']);
        return $html;
    }
    
    public function getMergeEntriesWidgetHtml($arr){
        if (!isset($arr['html'])){$arr['html']='';}
        // command processing
        $result=[];
        $formData=$this->oc['SourcePot\Datapool\Foundation\Element']->formProcessing(__CLASS__,__FUNCTION__);
        if (isset($formData['cmd']['run'])){
            $result=$this->runMergeEntries($arr['selector'],0);
        } else if (isset($formData['cmd']['test'])){
            $result=$this->runMergeEntries($arr['selector'],1);
        }
        // build html
        $btnArr=['tag'=>'input','type'=>'submit','callingClass'=>__CLASS__,'callingFunction'=>__FUNCTION__];
        $matrix=[];
        $btnArr['value']='Test';
        $btnArr['key']=['test'];
        $matrix['Commands']['Test']=$btnArr;
        $btnArr['value']='Run';
        $btnArr['key']=['run'];
        $matrix['Commands']['Run']=$btnArr;
        $arr['html'].=$this->oc['SourcePot\Datapool\Tools\HTMLbuilder']->table(['matrix'=>$matrix,'style'=>'clear:left;','hideHeader'=>TRUE,'hideKeys'=>TRUE,'keep-element-content'=>TRUE,'caption'=>'Merge entries']);
        foreach($result as $caption=>$matrix){
            $appArr=['html'=>$this->oc['SourcePot\Datapool\Tools\HTMLbuilder']->table(['matrix'=>$matrix,'hideHeader'=>FALSE,'hideKeys'=>FALSE,'keep-element-content'=>TRUE,'caption'=>$caption])];
            $appArr['icon']=$caption;
            if ($caption==='Mergeed'){$appArr['open']=TRUE;}
            $arr['html'].=$this->oc['SourcePot\Datapool\Tools\HTMLbuilder']->app($appArr);
        }
        $arr['wrapperSettings']=['style'=>['width'=>'fit-content']];
        return $arr;
    }

    private function getMergeEntriesSettings($callingElement){
        $html='';
        if ($this->oc['SourcePot\Datapool\Foundation\Access']->isContentAdmin()){
            $html.=$this->oc['SourcePot\Datapool\Foundation\Container']->container('Merging params '.($callingElement['EntryId']??''),'generic',$callingElement,['method'=>'getMergeEntriesParamsHtml','classWithNamespace'=>__CLASS__],[]);
            $html.=$this->oc['SourcePot\Datapool\Foundation\Container']->container('Merging rules'.($callingElement['EntryId']??''),'generic',$callingElement,['method'=>'getMergeRulesHtml','classWithNamespace'=>__CLASS__],[]);
            $html.=$this->oc['SourcePot\Datapool\Foundation\Container']->container('Mapping rules'.($callingElement['EntryId']??''),'generic',$callingElement,['method'=>'getMappingRulesHtml','classWithNamespace'=>__CLASS__],[]);
        }
        return $html;
    }
    
    public function getMergeEntriesParamsHtml($arr){
        if (!isset($arr['html'])){$arr['html']='';}
        $arr['html'].=$this->mergingParams($arr['selector']);
        return $arr;
    }

    public function getMergeRulesHtml($arr){
        if (!isset($arr['html'])){$arr['html']='';}
        $arr['html'].=$this->mergingIntraEntryRules($arr['selector']);
        $arr['html'].=$this->mergingInterEntryRules($arr['selector']);
        return $arr;
    }
    
    public function getMappingRulesHtml($arr){
        if (!isset($arr['html'])){$arr['html']='';}
        $arr['html'].=$this->mappingRules($arr['selector']);
        return $arr;
    }
    
    public function mergingParams($callingElement){
        // build content structure
        $contentStructure=self::CONTENT_STRUCTURE_PARAMS;
        $contentStructure=$this->oc['SourcePot\Datapool\Foundation\DataExplorer']->finalizeContentStructure($contentStructure,$callingElement);
        // get calling element and add content structure
        $arr=$this->oc['SourcePot\Datapool\Foundation\DataExplorer']->callingElement2arr(__CLASS__,__FUNCTION__,$callingElement,TRUE);
        $arr['contentStructure']=$contentStructure;
        $arr['caption']='Merge settings: Select a destination for merged entries';
        $arr['noBtns']=TRUE;
        $row=$this->oc['SourcePot\Datapool\Tools\HTMLbuilder']->entry2row($arr);
        return $this->oc['SourcePot\Datapool\Tools\HTMLbuilder']->table(['matrix'=>['Parameter'=>$row],'style'=>'clear:left;','hideHeader'=>FALSE,'hideKeys'=>TRUE,'keep-element-content'=>TRUE,'caption'=>$arr['caption']]);
    }

    private function mergingIntraEntryRules($callingElement){
        // build content structure
        $contentStructure=self::CONTENT_STRUCTURE_INTRA_ENTRY_RULES;
        $contentStructure=$this->oc['SourcePot\Datapool\Foundation\DataExplorer']->finalizeContentStructure($contentStructure,$callingElement);
        // get calling element and add content structure
        $arr=$this->oc['SourcePot\Datapool\Foundation\DataExplorer']->callingElement2arr(__CLASS__,__FUNCTION__,$callingElement,TRUE);
        $arr['contentStructure']=$contentStructure;
        $arr['caption']='Rules for merging values within each entry';
        $html=$this->oc['SourcePot\Datapool\Tools\HTMLbuilder']->entryListEditor($arr);
        return $html;
    }
    
    private function mergingInterEntryRules($callingElement){
        $base=$this->oc['SourcePot\Datapool\Foundation\DataExplorer']->callingElement2settings(__CLASS__,__FUNCTION__,$callingElement,[]);
        // build content structure
        $contentStructure=self::CONTENT_STRUCTURE_INTER_ENTRY_RULES;
        foreach($base['mergingintraentryrules'] as $rule){
            $flatKey=$rule['Content']['Target column'].\SourcePot\Datapool\Root::ONEDIMSEPARATOR.$rule['Content']['Target key'];
            $contentStructure['Select value by key to be merged']['addColumns'][$flatKey]=$this->oc['SourcePot\Datapool\Tools\MiscTools']->flatKey2label($flatKey);
        }
        $contentStructure=$this->oc['SourcePot\Datapool\Foundation\DataExplorer']->finalizeContentStructure($contentStructure,$callingElement);
        // get calling element and add content structure
        $arr=$this->oc['SourcePot\Datapool\Foundation\DataExplorer']->callingElement2arr(__CLASS__,__FUNCTION__,$callingElement,TRUE);
        $arr['contentStructure']=$contentStructure;
        $arr['caption']='Rules for merging values between entries';
        $html=$this->oc['SourcePot\Datapool\Tools\HTMLbuilder']->entryListEditor($arr);
        return $html;
    }
        
    private function mappingRules($callingElement){
        $base=$this->oc['SourcePot\Datapool\Foundation\DataExplorer']->callingElement2settings(__CLASS__,__FUNCTION__,$callingElement,[]);
        // build content structure
        $contentStructure=self::CONTENT_STRUCTURE_MAPPING;
        $contentStructure=$this->oc['SourcePot\Datapool\Foundation\DataExplorer']->finalizeContentStructure($contentStructure,$callingElement);
        foreach($base['merginginterentryrules'] as $rule){
            $flatKey=$rule['Content']['Target column'].\SourcePot\Datapool\Root::ONEDIMSEPARATOR.$rule['Content']['Target key'];
            $contentStructure['Select value by key']['addColumns'][$flatKey]=$this->oc['SourcePot\Datapool\Tools\MiscTools']->flatKey2label($flatKey);
        }
        // get calling element and add content structure
        $arr=$this->oc['SourcePot\Datapool\Foundation\DataExplorer']->callingElement2arr(__CLASS__,__FUNCTION__,$callingElement,TRUE);
        $arr['contentStructure']=$contentStructure;
        $arr['caption']='Rules for direct mapping after merging entries';
        $html=$this->oc['SourcePot\Datapool\Tools\HTMLbuilder']->entryListEditor($arr);
        return $html;
    }
    
    private function runMergeEntries($callingElement,$testRun=1){
        $base=['mergingparams'=>[],'mergingrules'=>[],'processId'=>$callingElement['EntryId']];
        $base=$this->oc['SourcePot\Datapool\Foundation\DataExplorer']->callingElement2settings(__CLASS__,__FUNCTION__,$callingElement,$base);
        // no time limit for normal runs, also if entries are moved: a group must never be merged partly
        $result=$this->oc['SourcePot\Datapool\Foundation\DataExplorer']->initProcessorResult(__CLASS__,$testRun,1);
        // loop through entries, never use data of a previous run
        $this->caches=$this->sourceEntryIds=[];
        foreach($this->oc['SourcePot\Datapool\Foundation\Database']->entryIterator($callingElement['Content']['Selector'],TRUE) as $sourceEntry){
            $result=$this->oc['SourcePot\Datapool\Foundation\DataExplorer']->updateProcessorResult($result,$sourceEntry);
            if ($result['cntr']['timeLimitReached']){
                break;
            } else if (!$result['cntr']['isSkipRow']){
                $result=$this->mergeEntries($base,$sourceEntry,$result,$testRun);
            }
        }
        // finalize computations, save target entry and present result
        $params=current($base['mergingparams'])['Content'];
        $targetSelector=$base['entryTemplates'][$params['Target']]??[];
        $keepSourceEntries=boolval(intval($params['Keep source entries']??1));
        foreach($this->caches as $groupingColumnValue=>$flatSourceEntry){
            $groupingColumnValue=strval($groupingColumnValue); // php converts numeric array keys to int
            $flatSourceEntry=$this->oc['SourcePot\Datapool\Foundation\Computations']->combineAll($flatSourceEntry,$groupingColumnValue);
            // mapping
            $flatSourceEntry['Name']=$groupingColumnValue;
            $result=$this->mapEntry($base,$flatSourceEntry,$result,$testRun);
            $flatSourceEntry=$result['flatSourceEntry'];
            unset($result['flatSourceEntry']);
            // create or update target entry
            $updatedSourceEntry=$this->oc['SourcePot\Datapool\Tools\MiscTools']->flat2arr($flatSourceEntry);
            $targetEntry=$this->oc['SourcePot\Datapool\Foundation\Database']->moveEntryOverwriteTarget($updatedSourceEntry,$targetSelector,TRUE,$testRun,TRUE);
            $moveContext=$targetEntry['moveEntryOverwriteTarget']??[];
            // copyAttachedFile is set only if the target was saved
            if ($testRun || !empty($moveContext['copyAttachedFile']) || !empty($moveContext['sourceTargetEntryIdMatch'])){
                if (!$testRun){
                    $targetEntry=$this->oc['SourcePot\Datapool\Foundation\Database']->removeFileFromEntry($targetEntry);
                    if (!$keepSourceEntries && !empty($moveContext['copyAttachedFile'])){
                        $this->deleteMergedSourceEntries($updatedSourceEntry['Source'],$groupingColumnValue,$targetEntry);
                    }
                }
                $result['Statistics']['Entries moved (success)']['Value']++;
            } else {
                $result['Statistics']['Entries moved (failure)']['Value']++;
            }
            if (count($result)<20){
                $result['Target entry "'.$groupingColumnValue.'"']=$this->oc['SourcePot\Datapool\Tools\MiscTools']->arr2matrix($targetEntry);
            }
        }
        return $this->oc['SourcePot\Datapool\Foundation\DataExplorer']->finalizeProcessorResult($result);
    }
    
    /**
    * Deletes all source entries of a merged group including the attached files.
    * A single statement is used, i.e. either all or none of the entries are deleted and a group can't be left incomplete.
    */
    private function deleteMergedSourceEntries(string $source,string $groupingColumnValue,array $targetEntry):void
    {
        $inputs=$entryIds=[];
        foreach($this->sourceEntryIds[$groupingColumnValue]??[] as $index=>$entryId){
            if ($source===($targetEntry['Source']??'') && $entryId===($targetEntry['EntryId']??'')){continue;}
            $inputs[':id'.$index.'x']=$entryId;
            $entryIds[]=$entryId;
        }
        $database=$this->oc['SourcePot\Datapool\Foundation\Database'];
        if (empty($inputs) || !$database->isValidTable($source)){return;}
        $stmt=$database->executeStatement('DELETE FROM `'.$source.'` WHERE `EntryId` IN ('.implode(',',array_keys($inputs)).');',$inputs);
        if ($stmt->errorCode()!=='00000'){
            $this->oc['logger']->log('error','Merging "{group}": failed to delete the source entries, they will be merged again.',['group'=>$groupingColumnValue]);
            return;
        }
        $database->addStatistic('deleted',$stmt->rowCount());
        foreach($entryIds as $entryId){
            $database->removeFile($this->oc['SourcePot\Datapool\Foundation\Filespace']->selector2file(['Source'=>$source,'EntryId'=>$entryId]));
        }
    }

    private function mapEntry($base,$flatSourceEntry,$result,$testRun):array
    {
        $flatSourceEntry=$this->oc['SourcePot\Datapool\Tools\MiscTools']->arr2flat($flatSourceEntry);
        foreach($base['mappingrules']??[] as $mappingRuleId=>$mappingRule){
            $ruleKey=$this->oc['SourcePot\Datapool\Foundation\Database']->orderedListComps($mappingRuleId)[0];
            $sourceConstValue=$sourceValueByKey='-';
            $targetValue='';
            $hasValue=TRUE;
            if ($mappingRule['Content']['Select value by key']==='useValue'){
                $sourceConstValue=$targetValue=$mappingRule['Content']['... or constant']??'';
            } else {
                if (!isset($flatSourceEntry[$mappingRule['Content']['Select value by key']])){
                    $hasValue=FALSE;
                    $sourceValueByKey='<b>ERROR: No source value was found.<br/>Check if the source value is an array data type.<br/>Mapping only works with scalar types...</b>';
                } else {
                    // '-' is used for an empty string only, 0 is a valid value
                    $targetValue=$flatSourceEntry[$mappingRule['Content']['Select value by key']];
                    $sourceValueByKey=$targetValue=($targetValue==='')?'-':$targetValue;
                } 
            }
            if ($hasValue){
                $targetValue=$this->oc['SourcePot\Datapool\Foundation\Computations']->convert($targetValue,$mappingRule['Content']['Target data type']);
                $this->oc['SourcePot\Datapool\Foundation\Computations']->add2combineCache($mappingRule['Content']['Combine'],$mappingRule['Content']['Target column'],$mappingRule['Content']['Target key'],$targetValue);
            }
            // compile result
            $flatTargetValueHtml=$this->oc['SourcePot\Datapool\Tools\MiscTools']->arr2matrix($targetValue);
            $flatTargetValueHtml=$this->oc['SourcePot\Datapool\Tools\HTMLbuilder']->table(['matrix'=>$flatTargetValueHtml,'hideHeader'=>TRUE,'hideKeys'=>TRUE,'keep-element-content'=>TRUE]);
            $result['Mapping "'.$flatSourceEntry['Name'].'"']['Rule '.$ruleKey]=[
                'Select value by key'=>$sourceValueByKey,
                '... or constant'=>$sourceConstValue,
                'Target key'=>$this->oc['SourcePot\Datapool\Tools\MiscTools']->flatKey2label($mappingRule['Content']['Target column'].\SourcePot\Datapool\Root::ONEDIMSEPARATOR.$mappingRule['Content']['Target key']),
                'Target value'=>$flatTargetValueHtml,
            ];
        }
        $result['flatSourceEntry']=$this->oc['SourcePot\Datapool\Foundation\Computations']->combineAll($flatSourceEntry);
        return $result;
    }
    
    private function mergeEntries($base,$sourceEntry,$result,$testRun):array
    {
        $flatSourceEntry=$this->oc['SourcePot\Datapool\Tools\MiscTools']->arr2flat($sourceEntry);
        // enrich source entry, process intra entry merge rules
        $cacheArr=[];
        foreach($base['mergingintraentryrules']??[] as $intraEntryRuleId=>$intraEntryRule){
            $ruleKey=$this->oc['SourcePot\Datapool\Foundation\Database']->orderedListComps($intraEntryRuleId)[0];
            $keyNeedle=$intraEntryRule['Content']['Select value by key to be merged']??'__MISSING_KEY__';
            $combineOperation=$intraEntryRule['Content']['Combine']??key(\SourcePot\Datapool\Foundation\Computations::COMBINE_OPTIONS);
            $toDataType=$intraEntryRule['Content']['To data type']??'string';
            // each key of an array column has its own data type
            $cacheKey=in_array($intraEntryRule['Content']['Target column'],['Content','Params'],TRUE)?$intraEntryRule['Content']['Target key']:'';
            $cacheId=$this->oc['SourcePot\Datapool\Tools\MiscTools']->getHash([$intraEntryRule['Content']['Target column'],$combineOperation,$cacheKey],TRUE);
            $cacheArr[$cacheId]['__COLUMN__']=$intraEntryRule['Content']['Target column'];
            $cacheArr[$cacheId]['__OPERATION__']=$combineOperation;
            $cacheArr[$cacheId]['__DATATYPE__']=$toDataType;
            $cacheArr[$cacheId]['__VALUES__']=$cacheArr[$cacheId]['__VALUES__']??[];
            foreach($flatSourceEntry as $key=>$value){
                if (strpos($key,$keyNeedle)===FALSE){continue;}
                $cacheArr[$cacheId]['__VALUES__'][$intraEntryRule['Content']['Target key']][]=$this->oc['SourcePot\Datapool\Foundation\Computations']->adjustDatatypeBasedOnOperation($value,$combineOperation);
            }
        }
        foreach($cacheArr as $cacheId=>$cache){
            $flatSourceEntry=$this->oc['SourcePot\Datapool\Foundation\Computations']->combine($flatSourceEntry,$cache);
        }
        $flatSourceEntry=$this->oc['SourcePot\Datapool\Tools\MiscTools']->arr2flat($flatSourceEntry);
        // create target entry, process inter entries merge rules
        $params=current($base['mergingparams'])['Content'];
        $groupingColumn=$params['Grouping column']??'Folder';
        $sourceEntry['Name']=$params['New entry name'];
        foreach($base['merginginterentryrules']??[] as $interEntryRuleId=>$interEntryRule){
            $ruleKey=$this->oc['SourcePot\Datapool\Foundation\Database']->orderedListComps($interEntryRuleId)[0];
            $combineOperation=$interEntryRule['Content']['Combine']??key(\SourcePot\Datapool\Foundation\Computations::COMBINE_OPTIONS);
            $column=$interEntryRule['Content']['Target column'];
            $key=$interEntryRule['Content']['Target key'];
            $value=$flatSourceEntry[$interEntryRule['Content']['Select value by key to be merged']];
            $dataType=$interEntryRule['Content']['To data type'];
            if (!empty($column)){
                $this->oc['SourcePot\Datapool\Foundation\Computations']->add2combineCache($combineOperation,$column,$key,$value,$flatSourceEntry[$groupingColumn],$dataType);
            }
        }
        $this->caches[$flatSourceEntry[$groupingColumn]]=$flatSourceEntry;
        $this->sourceEntryIds[$flatSourceEntry[$groupingColumn]][]=$sourceEntry['EntryId'];
        return $result;
    }

}
?>
