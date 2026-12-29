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

class CanvasProcessing implements \SourcePot\Datapool\Interfaces\Processor{
    
    private $oc=[];
    
    // a step which was aborted without a known reason, e.g. server restart, is started again but not more often than this
    private const MAX_STARTS_WITHOUT_RESULT=3;

    private $runningStep=NULL;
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

    public function loadOc(array $oc):void
    {
        $this->oc=$oc;
    }

    public function init():void
    {
        $this->entryTemplate=$this->oc['SourcePot\Datapool\Foundation\Database']->getEntryTemplateCreateTable($this->entryTable,__CLASS__);
    }

    public function getEntryTable():string
    {
        return $this->entryTable;
    }
    
    public function getEntryTemplate():array
    {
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
    public function dataProcessor(array $callingElementSelector=[],string $action='info'):array|string|bool
    {
        $callingElement=$this->oc['SourcePot\Datapool\Foundation\Database']->entryById($callingElementSelector,TRUE);
        if (empty($callingElement)){
            return TRUE;
        } else {
            return match($action){
                'run'=>$this->runCanvasProcessing($callingElement,FALSE),
                'test'=>$this->runCanvasProcessing($callingElement,TRUE),
                'widget'=>$this->getCanvasProcessingWidget($callingElement),
                'settings'=>$this->getCanvasProcessingSettings($callingElement),
                'info'=>$this->getCanvasProcessingInfo($callingElement),
            };
        }
    }

    private function getCanvasProcessingWidget(array $callingElement):string
    {
        return $this->oc['SourcePot\Datapool\Foundation\Container']->container('Canvas processing','generic',$callingElement,['method'=>'getCanvasProcessingWidgetHtml','classWithNamespace'=>__CLASS__],[]);
    }
    
    private function getCanvasProcessingInfo($callingElement):string{
        $matrix=[];
        $html=$this->oc['SourcePot\Datapool\Tools\HTMLbuilder']->table(['matrix'=>$matrix,'hideHeader'=>TRUE,'hideKeys'=>FALSE,'keep-element-content'=>TRUE,'caption'=>'Info']);
        $html=$this->oc['SourcePot\Datapool\Tools\HTMLbuilder']->app(['html'=>$html,'icon'=>'?']);
        return $html;
    }

    public function getCanvasProcessingWidgetHtml(array $arr):array
    {
        $arr['html']=$arr['html']??'';
        // command processing
        $result=[];
        $formData=$this->oc['SourcePot\Datapool\Foundation\Element']->formProcessing(__CLASS__,__FUNCTION__);
        if (isset($formData['cmd']['run'])){
            $result=$this->runCanvasProcessing($arr['selector'],FALSE);
        } else if (isset($formData['cmd']['test'])){
            $result=$this->runCanvasProcessing($arr['selector'],TRUE);
        } else if (isset($formData['cmd']['reset'])){
            $result=$this->runCanvasProcessing($arr['selector'],2);
        }
        // get gurrent state
        $stateEntrySelector=$this->getCanvasProcessingStateSelector($arr['selector']);
        $state=$this->oc['SourcePot\Datapool\Foundation\Database']->hasEntry($stateEntrySelector,TRUE);
        $step=$this->oc['SourcePot\Datapool\Foundation\Database']->orderedListComps(key($state['Content']?:['0001___Done'=>'All done']))[0];
        // build html
        $btnArr=['tag'=>'input','type'=>'submit','callingClass'=>__CLASS__,'callingFunction'=>__FUNCTION__];
        $matrix=[];
        $btnArr['value']='Test';
        $btnArr['key']=['test'];
        $matrix['Commands']['Test']=$btnArr;
        $btnArr['value']='Run';
        $btnArr['key']=['run'];
        $matrix['Commands']['Run']=$btnArr;
        $btnArr['value']='Reset';
        $btnArr['key']=['reset'];
        $matrix['Commands']['Reset']=$btnArr;
        $matrix['Commands']['State']='Current key: <b>'.$step.'</b>';
        $arr['html'].=$this->oc['SourcePot\Datapool\Tools\HTMLbuilder']->table(['matrix'=>$matrix,'style'=>'clear:left;','hideHeader'=>TRUE,'hideKeys'=>TRUE,'keep-element-content'=>TRUE,'caption'=>'CanvasProcessing widget']);
        foreach($result as $caption=>$matrix){
            $arr['html'].=$this->oc['SourcePot\Datapool\Tools\HTMLbuilder']->table(['matrix'=>$matrix,'hideHeader'=>FALSE,'hideKeys'=>FALSE,'keep-element-content'=>TRUE,'caption'=>$caption]);
        }
        $arr['wrapperSettings']=['style'=>['width'=>'fit-content']];
        return $arr;
    }

    private function getCanvasProcessingSettings(array $callingElement):string
    {
        if ($this->oc['SourcePot\Datapool\Foundation\Access']->isContentAdmin()){
            $html=$this->oc['SourcePot\Datapool\Foundation\Container']->container('CanvasProcessing entries settings','generic',$callingElement,['method'=>'getCanvasProcessingSettingsHtml','classWithNamespace'=>__CLASS__],[]);
        }
        return $html??'';
    }
    
    public function getCanvasProcessingSettingsHtml(array $arr):array
    {
        $arr['html']=$arr['html']??'';
        $arr['html'].=$this->canvasProcessingRules($arr['selector']);
        return $arr;
    }
    
    private function canvasProcessingRules(array $callingElement):string
    {
        $contentStructure=['Process'=>['method'=>'canvasElementSelect','excontainer'=>TRUE],];
        if (!isset($callingElement['Content']['Selector']['Source'])){return '';}
        $arr=$this->oc['SourcePot\Datapool\Foundation\DataExplorer']->callingElement2arr(__CLASS__,__FUNCTION__,$callingElement,TRUE);
        $arr['contentStructure']=$contentStructure;
        $arr['caption']='Canvas elements to process...';
        $html=$this->oc['SourcePot\Datapool\Tools\HTMLbuilder']->entryListEditor($arr);
        return $html;
    }
    
    public function runCanvasProcessingOnClass(string $class,$isTestRun=FALSE):array
    {
        $canvasElements=$this->oc['SourcePot\Datapool\Foundation\DataExplorer']->getCanvasElements($class,'',FALSE);
        foreach($canvasElements as $canvasElement){
            if (($canvasElement['Content']['Widgets']['Processor']??'')!==__CLASS__){
                continue;
            }
            $result=$this->runCanvasProcessing($canvasElement,$isTestRun);
            break;
        }
        return $result??['Notice'=>'No canvas processing element found for '.$class];
    }
    
    public function runCanvasProcessing(array $callingElement,bool|int $isTestRun=TRUE):array
    {
        $result=$this->oc['SourcePot\Datapool\Foundation\DataExplorer']->initProcessorResult(__CLASS__,$isTestRun);
        // get rules, i.e. canvas elements to process
        $rules2process=[];
        $stateSelector=$this->getCanvasProcessingStateSelector($callingElement);
        $settings=$this->oc['SourcePot\Datapool\Foundation\Database']->hasEntry($stateSelector,TRUE);
        if ($isTestRun===2){
            $settings['Content']=NULL;
            $settings=$this->oc['SourcePot\Datapool\Foundation\Database']->updateEntry($settings,TRUE);
            $result['Statistics']['Info']['Value']='Canvas element stack emptied';
            return $result;
        }
        if (empty($settings['Content'])){
            $base=$this->oc['SourcePot\Datapool\Foundation\DataExplorer']->callingElement2settings(__CLASS__,__FUNCTION__,$callingElement,['canvasprocessingrules'=>[]]);
            foreach($base['canvasprocessingrules'] as $ruleEntryId=>$rule){
                $rules2process[$ruleEntryId]=['Source'=>$this->oc['SourcePot\Datapool\Foundation\DataExplorer']->getEntryTable(),'EntryId'=>$rule['Content']['Process']];
            }
            ksort($rules2process);
            $settings=array_merge($stateSelector,['Content'=>$rules2process,'Read'=>'ALL_DATA_R','Write'=>'ALL_CONTENTADMIN_R','Owner'=>'SYSTEM']);
            $settings=$this->oc['SourcePot\Datapool\Foundation\Database']->updateEntry($settings,TRUE);
        } else {
            $rules2process=$settings['Content'];
        }
        // process canvas element
        $infoMsg=[];
        foreach($rules2process as $ruleId=>$canvasElement2process){
            $step=$this->oc['SourcePot\Datapool\Foundation\Database']->getOrderedListIndexFromEntryId(strval($ruleId));
            $canvasElement=$this->oc['SourcePot\Datapool\Foundation\Database']->entryById($canvasElement2process,TRUE);
            $processor=$canvasElement['Content']['Widgets']['Processor']??'';
            $startCount=(($settings['Params']['Step in progress']['id']??'')===strval($ruleId))?intval($settings['Params']['Step in progress']['starts']):0;
            if ($startCount>=self::MAX_STARTS_WITHOUT_RESULT){
                $result=$this->stepFailed($result,$canvasElement,'aborted '.$startCount.' times without a known reason');
                $infoMsg[]='Error, step skipped...';
                $rules2process[$ruleId]=NULL;
            } else if (isset($this->oc[$processor])){
                $settings['Params']['Step in progress']=['id'=>strval($ruleId),'starts'=>$startCount+1];
                $settings=$this->oc['SourcePot\Datapool\Foundation\Database']->updateEntry($settings,TRUE);
                if ($this->runningStep===NULL){register_shutdown_function([$this,'stepShutdown']);}
                $this->runningStep=['active'=>TRUE,'ruleId'=>$ruleId,'stateSelector'=>$stateSelector,'canvasElement'=>$canvasElement];
                $initResult=$result;
                try{
                    $result=$this->oc[$processor]->dataProcessor($canvasElement,$isTestRun?'test':'run');
                    $result=is_array($result)?$result:$initResult;
                } catch(\Throwable $e){
                    $result=$this->stepFailed($initResult,$canvasElement,$e->getMessage());
                }
                $this->runningStep['active']=FALSE;
                if ($result['cntr']['stepFailed']??FALSE){
                    $infoMsg[]='Error, step skipped...';
                    $rules2process[$ruleId]=NULL;
                } else if ($result['cntr']['incompleteRun']??FALSE){
                    $infoMsg[]='Incomplete run (this step will be processed again)...';
                } else {
                    $infoMsg[]='Completed...';
                    $rules2process[$ruleId]=NULL;
                }
            } else {
                $infoMsg[]='Processor missing...';
                $rules2process[$ruleId]=NULL;
            }
            if (empty($canvasElement['Content']['Style']['Text'])){
                $infoMsg[]='<b>ERROR: CANVAS ELEMENT NOT FOUND</b>';
            } else {
                $infoMsg[]='<b>step '.$step.'</b>, canvas element <b>'.$canvasElement['Content']['Style']['Text'].'</b>';
            }
            $result['Statistics']['-----------------------------------']['Value']='--------------------------------------------';
            $result['Statistics']['Canvas Processing']['Value']=implode('<br/>',$infoMsg);
            break;
        }
        $settings['Content']=$rules2process;
        $settings['Params']['Step in progress']=NULL;
        $settings=$this->oc['SourcePot\Datapool\Foundation\Database']->updateEntry($settings,TRUE);
        return $result;
    }

    private function stepFailed(array $result,array $canvasElement,string $msg):array
    {
        $this->oc['logger']->log('error','Canvas processing of "{app}", element "{element}" failed, this step was skipped: {msg}',['app'=>$canvasElement['Folder']??'','element'=>$canvasElement['Content']['Style']['Text']??'','msg'=>$msg]);
        $result['cntr']['stepFailed']=TRUE;
        return $this->oc['SourcePot\Datapool\Foundation\DataExplorer']->finalizeProcessorResult($result);
    }

    /**
    * Called by PHP when the script ends. If a step was aborted because the time limit was exceeded, it will be processed again.
    * After any other fatal error, the step is skipped.
    */
    public function stepShutdown():void
    {
        if (empty($this->runningStep['active'])){return;}
        $this->runningStep['active']=FALSE;
        $error=error_get_last();
        if (!in_array($error['type']??0,[E_ERROR,E_CORE_ERROR,E_COMPILE_ERROR,E_USER_ERROR,E_RECOVERABLE_ERROR],TRUE)){return;}
        \SourcePot\Datapool\Foundation\Job::prepareShutdown();
        try{
            $state=$this->runningStep['stateSelector'];
            $state['Params']['Step in progress']=NULL;
            if (!\SourcePot\Datapool\Foundation\Job::isTimeLimitError($error)){
                $state['Content'][$this->runningStep['ruleId']]=NULL;
                $canvasElement=$this->runningStep['canvasElement'];
                $this->oc['logger']->log('error','Canvas processing of "{app}", element "{element}" was aborted, this step was skipped: {msg}',['app'=>$canvasElement['Folder']??'','element'=>$canvasElement['Content']['Style']['Text']??'','msg'=>$error['message']]);
            }
            $this->oc['SourcePot\Datapool\Foundation\Database']->updateEntry($state,TRUE);
        } catch(\Throwable $e){
            error_log(__CLASS__.': '.$e->getMessage());
        }
    }

    private function getCanvasProcessingStateSelector(array $callingElement):array|bool
    {
        $stateSelector=['Source'=>$this->getEntryTable(),'Group'=>'canvasProcessingState','Folder'=>'Rules to process','Name'=>$callingElement['EntryId']];
        return $this->oc['SourcePot\Datapool\Tools\MiscTools']->addEntryId($stateSelector,['Source','Group','Folder','Name'],'0','',FALSE);
    }
}
?>
