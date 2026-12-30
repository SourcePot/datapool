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

class MatchEntries implements \SourcePot\Datapool\Interfaces\Processor{
    
    private $oc=[];

    private const MAX_TABLE_LENGTH=50;
    
    private const CONTENT_STRUCTURE_PARAMS=[
        'Column to match'=>['method'=>'keySelect','value'=>'Name','standardColumsOnly'=>FALSE,'excontainer'=>TRUE],
        'Match with'=>['method'=>'canvasElementSelect','excontainer'=>TRUE],
        'Match with column'=>['method'=>'keySelect','value'=>'Name','standardColumsOnly'=>FALSE,'excontainer'=>TRUE],
        'Match type'=>['method'=>'select','value'=>'unycom','options'=>[],'excontainer'=>TRUE],
        'Match probability'=>['method'=>'select','value'=>80,'options'=>[99=>'=100',90=>'>90',80=>'>80',70=>'>70',60=>'>60',50=>'>50',45=>'>45',40=>'>40',30=>'>30',25=>'>25'],'excontainer'=>TRUE],
        'Match failure'=>['method'=>'canvasElementSelect','addColumns'=>[''=>'...'],'excontainer'=>TRUE],
        'Match success'=>['method'=>'canvasElementSelect','addColumns'=>[''=>'...'],'excontainer'=>TRUE],
        'Combine content'=>['method'=>'select','value'=>1,'excontainer'=>TRUE,'options'=>['No','Yes']],
        'Keep source entries'=>['method'=>'select','excontainer'=>TRUE,'value'=>1,'options'=>[0=>'No, move entries',1=>'Yes, copy entries']],
    ];

    private const CONTENT_STRUCTURE_RULES=[
        'On...'=>['method'=>'select','value'=>0,'options'=>['no match','match'],'excontainer'=>TRUE],
        'Map value or...'=>['method'=>'element','tag'=>'input','type'=>'text','excontainer'=>TRUE],
        '...value selected by'=>['method'=>'keySelect','value'=>'useValue','addSourceValueColumn'=>TRUE,'excontainer'=>TRUE],
        'Target data type'=>['method'=>'select','excontainer'=>TRUE,'value'=>'string','options'=>\SourcePot\Datapool\Foundation\Computations::DATA_TYPES,'keep-element-content'=>TRUE],
        'Target column'=>['method'=>'keySelect','excontainer'=>TRUE,'value'=>'Content','standardColumsOnly'=>TRUE],
        'Target key'=>['method'=>'element','tag'=>'input','type'=>'text','excontainer'=>TRUE],
    ];

    private $entryTable='';
    private $entryTemplate=[
        'Read'=>['type'=>'SMALLINT UNSIGNED','value'=>'ALL_MEMBER_R','Description'=>'This is the entry specific Read access setting. It is a bit-array.'],
        'Write'=>['type'=>'SMALLINT UNSIGNED','value'=>'ALL_CONTENTADMIN_R','Description'=>'This is the entry specific Read access setting. It is a bit-array.'],
    ];
    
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
     * @return string|bool Return the html-string or TRUE callingElement does not exist
     */
    public function dataProcessor(array $callingElementSelector=[],string $action='info'){
        $callingElement=$this->oc['SourcePot\Datapool\Foundation\Database']->entryById($callingElementSelector,TRUE);
        if (empty($callingElement)){
            return TRUE;
        } else {
            return match($action){
                'run'=>$this->runMatchEntries($callingElement,FALSE),
                'test'=>$this->runMatchEntries($callingElement,TRUE),
                'widget'=>$this->getMatchEntriesWidget($callingElement),
                'settings'=>$this->getMatchEntriesSettings($callingElement),
                'info'=>$this->getMatchEntriesInfo($callingElement),
            };
        }
    }

    private function getMatchEntriesWidget($callingElement){
        return $this->oc['SourcePot\Datapool\Foundation\Container']->container('Matching','generic',$callingElement,['method'=>'getMatchEntriesWidgetHtml','classWithNamespace'=>__CLASS__],[]);
    }
    
    private function getMatchEntriesInfo($callingElement){
        $matrix=[];
        $html=$this->oc['SourcePot\Datapool\Tools\HTMLbuilder']->table(['matrix'=>$matrix,'hideHeader'=>TRUE,'hideKeys'=>FALSE,'keep-element-content'=>TRUE,'caption'=>'Info']);
        $html=$this->oc['SourcePot\Datapool\Tools\HTMLbuilder']->app(['html'=>$html,'icon'=>'?']);
        return $html;
    }

    public function getMatchEntriesWidgetHtml($arr){
        if (!isset($arr['html'])){$arr['html']='';}
        // command processing
        $result=[];
        $formData=$this->oc['SourcePot\Datapool\Foundation\Element']->formProcessing(__CLASS__,__FUNCTION__);
        if (isset($formData['cmd']['run'])){
            $result=$this->runMatchEntries($arr['selector'],FALSE);
        } else if (isset($formData['cmd']['test'])){
            $result=$this->runMatchEntries($arr['selector'],TRUE);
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
        $arr['html'].=$this->oc['SourcePot\Datapool\Tools\HTMLbuilder']->table(['matrix'=>$matrix,'style'=>'clear:left;','hideHeader'=>TRUE,'hideKeys'=>TRUE,'keep-element-content'=>TRUE,'caption'=>'Match entries']);
        foreach($result as $caption=>$matrix){
            $appArr=['html'=>$this->oc['SourcePot\Datapool\Tools\HTMLbuilder']->table(['matrix'=>$matrix,'hideHeader'=>FALSE,'hideKeys'=>FALSE,'keep-element-content'=>TRUE,'caption'=>$caption])];
            $appArr['icon']=$caption;
            $arr['html'].=$this->oc['SourcePot\Datapool\Tools\HTMLbuilder']->app($appArr);
        }
        $arr['wrapperSettings']=['style'=>['width'=>'fit-content']];
        return $arr;
    }

    private function getMatchEntriesSettings($callingElement){
        $html='';
        if ($this->oc['SourcePot\Datapool\Foundation\Access']->isContentAdmin()){
            $html.=$this->oc['SourcePot\Datapool\Foundation\Container']->container('Matching entries settings','generic',$callingElement,['method'=>'getMatchEntriesSettingsHtml','classWithNamespace'=>__CLASS__],[]);
            $html.=$this->oc['SourcePot\Datapool\Foundation\Container']->container('Conditional mapping settings','generic',$callingElement,['method'=>'getConditionalMappingRulesHtml','classWithNamespace'=>__CLASS__],[]);
        }
        return $html;
    }
    
    public function getMatchEntriesSettingsHtml($arr){
        if (!isset($arr['html'])){$arr['html']='';}
        $arr['html'].=$this->matchingParams($arr['selector']);
        return $arr;
    }
    
    private function matchingParams($callingElement){
        if (empty($callingElement['Content']['Selector']['Source'])){return '';}
        $contentStructure=self::CONTENT_STRUCTURE_PARAMS;
        $contentStructure['Match type']['options']=$this->oc['SourcePot\Datapool\Foundation\Computations']->getMatchTypes();
        // add to match element to content structur
        $settings=$this->oc['SourcePot\Datapool\Foundation\DataExplorer']->callingElement2settings(__CLASS__,__FUNCTION__,$callingElement,[]);
        $params=current($settings[strtolower(__FUNCTION__)]??[]);
        $matchElement=['Source'=>$callingElement['Source'],'EntryId'=>$params['Content']['Match with']??''];
        $matchElement=$this->oc['SourcePot\Datapool\Foundation\Database']->entryById($matchElement,TRUE);
        $contentStructure['Match with column']+=$matchElement['Content']['Selector']??[];
        $contentStructure=$this->oc['SourcePot\Datapool\Foundation\DataExplorer']->finalizeContentStructure($contentStructure,$callingElement);
        // get calling element and add content structure
        $arr=$this->oc['SourcePot\Datapool\Foundation\DataExplorer']->callingElement2arr(__CLASS__,__FUNCTION__,$callingElement);
        $arr['contentStructure']=$contentStructure;
        $arr['caption']='Select column to match and the success/failure targets';
        $arr['noBtns']=TRUE;
        $row=$this->oc['SourcePot\Datapool\Tools\HTMLbuilder']->entry2row($arr);
        return $this->oc['SourcePot\Datapool\Tools\HTMLbuilder']->table(['matrix'=>['Parameter'=>$row],'style'=>'clear:left;','hideHeader'=>FALSE,'hideKeys'=>TRUE,'keep-element-content'=>TRUE,'caption'=>$arr['caption']]);
    }

    public function getConditionalMappingRulesHtml($arr){
        if (!isset($arr['html'])){$arr['html']='';}
        $arr['html'].=$this->conditionalMappingRules($arr['selector']);
        return $arr;
    }
    
    private function conditionalMappingRules($callingElement){
        // build content structure
        $contentStructure=self::CONTENT_STRUCTURE_RULES;
        $contentStructure=$this->oc['SourcePot\Datapool\Foundation\DataExplorer']->finalizeContentStructure($contentStructure,$callingElement);
        // get calling element and add content structure
        $arr=$this->oc['SourcePot\Datapool\Foundation\DataExplorer']->callingElement2arr(__CLASS__,__FUNCTION__,$callingElement);
        $arr['contentStructure']=$contentStructure;
        $arr['caption']='Map on match rules';
        return $this->oc['SourcePot\Datapool\Tools\HTMLbuilder']->entryListEditor($arr);
    }
    
    public function runMatchEntries($callingElement,$testRun=TRUE){
        $base=['matchingparams'=>[]];
        $base=$this->oc['SourcePot\Datapool\Foundation\DataExplorer']->callingElement2settings(__CLASS__,__FUNCTION__,$callingElement,$base);
        // loop through source entries and parse these entries
        $result=$this->oc['SourcePot\Datapool\Foundation\DataExplorer']->initProcessorResult(__CLASS__,$testRun,current($base['matchingparams'])['Content']['Keep source entries']??FALSE);
        $result['Matches']=[];
        $base['bestMatchKey']=$this->getBestMatchKey($base);
        foreach($this->oc['SourcePot\Datapool\Foundation\Database']->entryIterator($callingElement['Content']['Selector'],TRUE) as $entry){
            $result=$this->oc['SourcePot\Datapool\Foundation\DataExplorer']->updateProcessorResult($result,$entry);
            if ($result['cntr']['timeLimitReached']){
                break;
            } else if (!$result['cntr']['isSkipRow']){
                $result=$this->matchEntry($base,$entry,$result,$testRun);
            }
        }
        return $this->oc['SourcePot\Datapool\Foundation\DataExplorer']->finalizeProcessorResult($result);
    }
    
    /**
    * Column label of the "Matches" table, it is the same for all entries and only needs to be created once per run
    */
    private function getBestMatchKey(array $base):string
    {
        $params=current($base['matchingparams'])['Content']??[];
        if (empty($params['Match with'])){return 'Best match';}
        $canvasElement=current($this->oc['SourcePot\Datapool\Foundation\DataExplorer']->getCanvasElements(__CLASS__,$params['Match with']));
        if (empty($canvasElement)){return 'Best match';}
        $flatMatchKey=$this->oc['SourcePot\Datapool\Tools\MiscTools']->flatKey2label($params['Match with column']??'');
        return 'Best match<br/>'.$canvasElement['Content']['Style']['Text'].'['.$flatMatchKey.']';
    }

    private function matchEntry($base,$entry,$result,$testRun){
        $params=current($base['matchingparams']);
        if (!isset($base['entryTemplates'][$params['Content']['Match success']]) || !isset($base['entryTemplates'][$params['Content']['Match failure']])){
            $result['Errors']['Function '.__FUNCTION__]=['Value'=>'Params <i>Match success</i> or <i>Match failure</i> not set, match skipped.'];
            $result['Statistics']['errors']['Value']++;
            return $result;
        }
        $flatEntry=$this->oc['SourcePot\Datapool\Tools\MiscTools']->arr2flat($entry);
        // get best match
        $needle=$flatEntry[$params['Content']['Column to match']]??'__NO_VALUE__';
        $bestMatch=$this->oc['SourcePot\Datapool\Foundation\Computations']->matchEntry($needle,$base['entryTemplates'][$params['Content']['Match with']],$params['Content']['Match with column'],$params['Content']['Match type'],TRUE);
        // process best match
        $probability=round(100*$bestMatch['Content']['match']['probability']);
        $entry['Params']['Processed'][__CLASS__]=$probability;
        $isMatch=intval($params['Content']['Match probability'])<$probability;
        $mappingCaption=($isMatch)?'On match mapping (sample)':'No match mapping (sample)';
        $sampleCaption=($isMatch)?'Sample result <b>Match</b>':'Sample result <b>No match</b>';
        $targetId=$params['Content'][($isMatch)?'Match success':'Match failure'];
        $takeSample=(mt_rand(0,100)>70) || empty($result[$mappingCaption]);
        if ($isMatch && !empty($params['Content']['Combine content'])){
            $entry['Content']=array_merge($entry['Content'],$bestMatch['Content']);
        }
        $entry=$this->mapArr($base,$entry,$isMatch);
        if ($takeSample){$result[$mappingCaption]=$entry['__MAP_ARR__'];}
        unset($entry['__MAP_ARR__']);
        $entry=$this->oc['SourcePot\Datapool\Foundation\Database']->moveEntryOverwriteTarget($entry,$base['entryTemplates'][$targetId],TRUE,$testRun,$params['Content']['Keep source entries']);
        if ($takeSample){
            $sampleEntry=$this->oc['SourcePot\Datapool\Tools\MiscTools']->arr2entry($entry);
            $result[$sampleCaption]=$this->oc['SourcePot\Datapool\Tools\MiscTools']->arr2matrix($sampleEntry);
        }
        $result['Statistics'][($isMatch)?'Entries moved (success)':'Entries moved (failure)']['Value']++;
        if (count($result['Matches'])<self::MAX_TABLE_LENGTH){
            $flatBestMatch=$this->oc['SourcePot\Datapool\Tools\MiscTools']->arr2flat($bestMatch);
            $matchValue=$flatBestMatch[$params['Content']['Match with column']]??NULL;
            if ($isMatch && $matchValue===NULL){return $result;}
            $result['Matches'][$needle]=[$base['bestMatchKey']=>$matchValue??'','Match [%]'=>($matchValue===NULL)?0:$probability,'Match'=>$this->oc['SourcePot\Datapool\Tools\MiscTools']->bool2element($isMatch)];
        }
        return $result;
    }

    private function mapArr($base,$entry,$isMatch):array
    {
        $mapResult=$textColumns=[];
        $flatEntry=$this->oc['SourcePot\Datapool\Tools\MiscTools']->arr2flat($entry);
        $mappingRulse=$base['conditionalmappingrules']??[];
        foreach($mappingRulse as $ruleId=>$rule){
            $rowKey=$this->oc['SourcePot\Datapool\Foundation\Database']->orderedListComps($ruleId)[0];
            $mapResult[$rowKey]=['Source key'=>'','Value'=>'','Data type'=>'','Target key'=>'','Result'=>''];
            if (boolval($rule['Content']['On...']) xor $isMatch){continue;}
            if (empty($rule['Content']['Map value or...'])){
                $sourceKey=$rule['Content']['...value selected by'];
                $value=$flatEntry[$rule['Content']['...value selected by']]??'';
            } else {
                $sourceKey='CONST';
                $value=$rule['Content']['Map value or...'];
            }
            $convertedValue=$this->oc['SourcePot\Datapool\Foundation\Computations']->convert($value,$rule['Content']['Target data type']);
            $targetColumn=$rule['Content']['Target column'];
            $targetKey=$rule['Content']['Target key'];
            if (in_array($targetColumn,['Source','EntryId'],TRUE)){
                // these columns identify the source entry, moving the entry would fail or affect a different entry
                $this->oc['logger']->log('notice','Match rule "{rule}" skipped: mapping to column "{column}" is not allowed',['rule'=>$rowKey,'column'=>$targetColumn]);
                $mapResult[$rowKey]['Result']='Skipped, target column "'.$targetColumn.'" is not allowed';
                continue;
            } else if (in_array($targetColumn,['Content','Params'],TRUE)){
                // array column, an empty array column is a string within the flat entry
                if (!is_array($flatEntry[$targetColumn]??NULL)){$flatEntry[$targetColumn]=[];}
                $flatEntry[$targetColumn][$targetKey]=$convertedValue;
            } else {
                // text column, the values are joined when all rules are processed
                $convertedValue=$this->oc['SourcePot\Datapool\Foundation\Computations']->arr2value($convertedValue);
                $textColumns[$targetColumn][$targetKey]=$convertedValue;
            }
            if (is_array($convertedValue)){
                $resultValue=$this->oc['SourcePot\Datapool\Tools\MiscTools']->arr2matrix($convertedValue);
                $resultValue=$this->oc['SourcePot\Datapool\Tools\HTMLbuilder']->table(['matrix'=>$resultValue,'hideHeader'=>FALSE,'hideKeys'=>FALSE,'keep-element-content'=>TRUE]);
            } else {
                $resultValue=$convertedValue;
            }
            $mapResult[$rowKey]=['Source key'=>$this->oc['SourcePot\Datapool\Tools\MiscTools']->flatKey2label($sourceKey??''),'Value'=>$value,'Data type'=>$rule['Content']['Target data type'],'Target key'=>$targetColumn.' &rarr; '.$targetKey,'Result'=>$resultValue];
        }
        // same as CalcEntries: values are sorted by "Target key" and joined by "|"
        foreach($textColumns as $column=>$values){
            ksort($values);
            $flatEntry[$column]=implode('|',$values);
        }
        $entry=$this->oc['SourcePot\Datapool\Tools\MiscTools']->flat2arr($flatEntry);
        $entry['__MAP_ARR__']=$mapResult;
        return $entry;
    }

}
?>
