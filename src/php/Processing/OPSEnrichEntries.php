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

class OPSEnrichEntries implements \SourcePot\Datapool\Interfaces\Processor{

    private $oc=[];
    private $biblio;
    // result of the last enrichEntries() call: were entries transferred, did a transfer fail
    private $transfer=['done'=>FALSE,'failed'=>FALSE];

    private const CONTENT_STRUCTURE_PARAMS=[
        'OPS method'=>['method'=>'select','excontainer'=>TRUE,'value'=>'SourcePot\OPS\Biblio|legal','options'=>self::METHOD_OPTIONS,'keep-element-content'=>TRUE],
        'Map result key to'=>['method'=>'select','excontainer'=>TRUE,'value'=>'Name','options'=>['Group'=>'Group','Folder'=>'Folder','Name'=>'Name','EntryId'=>'EntryId',],'keep-element-content'=>TRUE],
        'Map result values to'=>['method'=>'select','excontainer'=>TRUE,'value'=>'Content','options'=>['Content'=>'Content','Params'=>'Params',],'keep-element-content'=>TRUE],
        'Target'=>['method'=>'canvasElementSelect','excontainer'=>TRUE],
        'Target on failure'=>['method'=>'canvasElementSelect','excontainer'=>TRUE],
        'Keep source entries'=>['method'=>'select','excontainer'=>TRUE,'value'=>1,'options'=>[0=>'No, move entries',1=>'Yes, copy entries']],
    ];
        
    private const CONTENT_STRUCTURE_RULES=[
        'Value source'=>['method'=>'keySelect','excontainer'=>TRUE,'value'=>'Name','standardColumsOnly'=>FALSE],
        'Regex match selector'=>['method'=>'element','tag'=>'input','type'=>'text','excontainer'=>TRUE],
        'Regex match index'=>['method'=>'element','tag'=>'input','type'=>'number','value'=>1,'excontainer'=>TRUE],
    ];

    private const MAX_REQUEST_COUNT_PER_RUN=3;
    private const ENRICHMENT_KEY='ops';
    private const DESCRIPTION='This processor enriches entries with data from the EPO Open Patent Service.';
    private const METHOD_OPTIONS=['SourcePot\OPS\Biblio|legal'=>'Biblio / Legal'];
    private const CREDENTIALS_DEF=[
        'Type'=>['@tag'=>'p','@default'=>'settings receiver','@Read'=>'NO_R'],
        'Content'=>[
            'appName'=>['@tag'=>'input','@type'=>'text','@default'=>'','placeholder'=>'Datapool','@excontainer'=>TRUE],
            'consumerKey'=>['@tag'=>'input','@type'=>'text','@default'=>'','@excontainer'=>TRUE],
            'consumerSecretKey'=>['@tag'=>'input','@type'=>'password','@default'=>'','@excontainer'=>TRUE],
            'Save'=>['@tag'=>'button','@value'=>'save','@element-content'=>'Save','@default'=>'save'],
            'Test credentials'=>['@tag'=>'button','@value'=>'save','@element-content'=>'Test credentials','@default'=>'testCredentials'],
        ],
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
        $this->oc['SourcePot\Datapool\Foundation\Definitions']->addDefintion('!'.__CLASS__,self::CREDENTIALS_DEF);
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
                'run'=>$this->runEnrichEntries($callingElement,$testRunOnly=FALSE),
                'test'=>$this->runEnrichEntries($callingElement,$testRunOnly=TRUE),
                'widget'=>$this->getEnrichEntriesWidget($callingElement),
                'settings'=>$this->getEnrichEntriesSettings($callingElement),
                'info'=>$this->getEnrichEntriesInfo($callingElement),
            };
        }
    }

    private function getEnrichEntriesWidget($callingElement){
        return $this->oc['SourcePot\Datapool\Foundation\Container']->container('Get enrich entries widget','generic',$callingElement,['method'=>'getEnrichEntriesWidgetHtml','classWithNamespace'=>__CLASS__],[]);
    }
    
     private function getEnrichEntriesInfo($callingElement){
        $matrix=[];
        $matrix['Description']=['<p style="width:40em;">'.self::DESCRIPTION.'</p>'];
        $html=$this->oc['SourcePot\Datapool\Tools\HTMLbuilder']->table(['matrix'=>$matrix,'hideHeader'=>TRUE,'hideKeys'=>TRUE,'keep-element-content'=>TRUE,'caption'=>'Info']);
        $html=$this->oc['SourcePot\Datapool\Tools\HTMLbuilder']->app(['html'=>$html,'icon'=>'Info']);
        return $html;
    }

    private function getCredentialsSetting()
    {
        $setting=['Class'=>__CLASS__,'EntryId'=>'credentials'];
        $setting['Content']=['appName'=>'Datapool','consumerKey'=>'','consumerSecretKey'=>''];
        return $this->oc['SourcePot\Datapool\Foundation\Filespace']->entryByIdCreateIfMissing($setting,TRUE);
    }

    public function getCredentialsHtml($arr):string
    {
        $open=FALSE;
        $setting=$this->getCredentialsSetting();
        $formData=$this->oc['SourcePot\Datapool\Foundation\Element']->formProcessing('SourcePot\Datapool\Foundation\Definitions','entry2form');
        if (isset($formData['cmd']['Content']['Test credentials'])){
            $accessToken=$this->renewAccessToken($setting['Content']);
            $matrix=$this->oc['SourcePot\Datapool\Tools\MiscTools']->arr2matrix($accessToken);
            $html=$this->oc['SourcePot\Datapool\Tools\HTMLbuilder']->table(['matrix'=>$matrix,'hideHeader'=>TRUE,'hideKeys'=>TRUE,'keep-element-content'=>TRUE,'caption'=>'OPS reply: access token']);
            $open=TRUE;
        } else {
            $html=$this->oc['SourcePot\Datapool\Foundation\Definitions']->entry2form($setting,FALSE);
        }
        $html=$this->oc['SourcePot\Datapool\Tools\HTMLbuilder']->app(['html'=>$html,'icon'=>'Credentials','open'=>$open]);
        return $html;
    }

    public function getEnrichEntriesWidgetHtml($arr){
        $arr['html']=$arr['html']??'';
        // command processing
        $result=[];
        $formData=$this->oc['SourcePot\Datapool\Foundation\Element']->formProcessing(__CLASS__,__FUNCTION__);
        if (isset($formData['cmd']['run'])){
            $result=$this->runEnrichEntries($arr['selector'],0);
        } else if (isset($formData['cmd']['test'])){
            $result=$this->runEnrichEntries($arr['selector'],1);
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
        $arr['html'].=$this->oc['SourcePot\Datapool\Tools\HTMLbuilder']->table(['matrix'=>$matrix,'style'=>'clear:left;','hideHeader'=>TRUE,'hideKeys'=>TRUE,'keep-element-content'=>TRUE,'caption'=>'Enriching']);
        foreach($result as $caption=>$matrix){
            $appArr=['html'=>$this->oc['SourcePot\Datapool\Tools\HTMLbuilder']->table(['matrix'=>$matrix,'hideHeader'=>FALSE,'hideKeys'=>FALSE,'keep-element-content'=>TRUE,'caption'=>$caption])];
            $appArr['icon']=$caption;
            if ($caption==='Enriched'){$appArr['open']=TRUE;}
            $arr['html'].=$this->oc['SourcePot\Datapool\Tools\HTMLbuilder']->app($appArr);
        }
        $arr['html'].=$this->getCredentialsHtml($arr);
        $arr['wrapperSettings']=['style'=>['width'=>'fit-content']];
        return $arr;
    }

    private function getEnrichEntriesSettings($callingElement){
        $idStoreAppArr=['html'=>$this->oc['SourcePot\Datapool\Foundation\Queue']->idStoreWidget($callingElement['EntryId']),'icon'=>'Already processed'];
        $html=$this->oc['SourcePot\Datapool\Tools\HTMLbuilder']->app($idStoreAppArr);
        if ($this->oc['SourcePot\Datapool\Foundation\Access']->isContentAdmin()){
            $html.=$this->oc['SourcePot\Datapool\Foundation\Container']->container('Enriching entries params','generic',$callingElement,['method'=>'getEnrichEntriesParamsHtml','classWithNamespace'=>__CLASS__],[]);
            $html.=$this->oc['SourcePot\Datapool\Foundation\Container']->container('Enriching entries rules','generic',$callingElement,['method'=>'getEnrichEntriesRulesHtml','classWithNamespace'=>__CLASS__],[]);
        }
        return $html;
    }
    
    public function getEnrichEntriesParamsHtml($arr){
        $callingElement=$arr['selector'];
        // build content structure
        $contentStructure=self::CONTENT_STRUCTURE_PARAMS;
        $contentStructure=$this->oc['SourcePot\Datapool\Foundation\DataExplorer']->finalizeContentStructure($contentStructure,$callingElement);
        // get calling element and add content structure
        $arr=$this->oc['SourcePot\Datapool\Foundation\DataExplorer']->callingElement2arr(__CLASS__,__FUNCTION__,$callingElement,TRUE);
        $callingElementArr['canvasCallingClass']=$callingElement['Folder'];
        $callingElementArr['contentStructure']=$contentStructure;
        $callingElementArr['caption']='Merginging control: Select target for enrichd entries';
        $callingElementArr['noBtns']=TRUE;
        $row=$this->oc['SourcePot\Datapool\Tools\HTMLbuilder']->entry2row($callingElementArr);
        $arr['html']=$this->oc['SourcePot\Datapool\Tools\HTMLbuilder']->table(['matrix'=>['Parameter'=>$row],'style'=>'clear:left;','hideHeader'=>FALSE,'hideKeys'=>TRUE,'keep-element-content'=>TRUE,'caption'=>$callingElementArr['caption']]);
        return $arr;
    }

    public function getEnrichEntriesRulesHtml($arr){
        $callingElement=$arr['selector'];
        // build content structure
        $contentStructure=self::CONTENT_STRUCTURE_RULES;
        $contentStructure=$this->oc['SourcePot\Datapool\Foundation\DataExplorer']->finalizeContentStructure($contentStructure,$callingElement);
        // get calling element and add content structure
        $arr=$this->oc['SourcePot\Datapool\Foundation\DataExplorer']->callingElement2arr(__CLASS__,__FUNCTION__,$callingElement,TRUE);
        $arr['contentStructure']=$contentStructure;
        $arr['caption']='Create application/documentation number rules';
        $arr['html']=$this->oc['SourcePot\Datapool\Tools\HTMLbuilder']->entryListEditor($arr);
        return $arr;
    }
    
    public function runEnrichEntries($callingElement,$testRun=1){
        // is required by runs started by the widget as well as by the canvas processing
        $credentials=$this->getCredentialsSetting()['Content'];
        $this->biblio=new \SourcePot\OPS\Biblio($credentials['appName'],$credentials['consumerKey'],$credentials['consumerSecretKey']);
        $base=['mergingparams'=>[],'mergingrules'=>[],'processId'=>$callingElement['EntryId']];
        $base=$this->oc['SourcePot\Datapool\Foundation\DataExplorer']->callingElement2settings(__CLASS__,__FUNCTION__,$callingElement,$base);
        // loop through source entries and parse these entries
        $this->oc['SourcePot\Datapool\Foundation\Database']->resetStatistic();
        $result=['Statistics'=>['Itmes already processed and skipped'=>['value'=>0]]];
        // loop through entries
        $requestCounter=0;
        $keepSource=!empty(current($base['getenrichentriesparamshtml'])['Content']['Keep source entries']);
        $selector=$callingElement['Content']['Selector'];
        foreach($this->oc['SourcePot\Datapool\Foundation\Database']->entryIterator($selector,TRUE) as $sourceEntry){
            if (empty($sourceEntry['Params']['File']['SpreadsheetIteratorClass'])){
                if ($this->oc['SourcePot\Datapool\Foundation\Queue']->idStoreHasId($callingElement['EntryId'],$sourceEntry['EntryId'])){
                    $result['Statistics']['Itmes already processed and skipped']['value']++;
                    continue;
                }
                $result=$this->enrichEntries($base,$sourceEntry,$result,$testRun,$keepSource);
                if ($testRun==0){
                    $this->oc['SourcePot\Datapool\Foundation\Queue']->idStoreAdd($callingElement['EntryId'],$sourceEntry['EntryId']);
                }    
                $requestCounter++;
                if ($requestCounter>=self::MAX_REQUEST_COUNT_PER_RUN){break;}
                sleep(1);
            } else {
                [$iteratorClass,$iteratorMethod]=$this->oc['SourcePot\Datapool\Tools\XLStools']->getIteratorClassMethod($sourceEntry);
                $doneId=$sourceEntry['EntryId'].'_transferDone';
                $failedId=$sourceEntry['EntryId'].'_transferFailed';
                $idStoreIds=[$doneId,$failedId];
                // 0 = first worksheet
                foreach($this->oc[$iteratorClass]->$iteratorMethod($sourceEntry,0) as $rowIndex=>$rowArr){
                    $idStoreId=$sourceEntry['EntryId'].'_'.$rowIndex;
                    $idStoreIds[]=$idStoreId;
                    if ($this->oc['SourcePot\Datapool\Foundation\Queue']->idStoreHasId($callingElement['EntryId'],$idStoreId)){
                        $result['Statistics']['Itmes already processed and skipped']['value']++;
                        continue;
                    }
                    $sourceEntry['Params']['File']['Spreadsheet']=$rowArr;
                    // the spreadsheet is required until the last row is processed
                    $result=$this->enrichEntries($base,$sourceEntry,$result,$testRun,TRUE);
                    if ($testRun==0){
                        $this->oc['SourcePot\Datapool\Foundation\Queue']->idStoreAdd($callingElement['EntryId'],$idStoreId);
                        if ($this->transfer['done']){$this->oc['SourcePot\Datapool\Foundation\Queue']->idStoreAdd($callingElement['EntryId'],$doneId);}
                        if ($this->transfer['failed']){$this->oc['SourcePot\Datapool\Foundation\Queue']->idStoreAdd($callingElement['EntryId'],$failedId);}
                    }
                    $requestCounter++;
                    if ($requestCounter>=self::MAX_REQUEST_COUNT_PER_RUN){break 2;}
                    sleep(1);
                }
                // all rows are processed -> remove the spreadsheet, each target entry has a copy of the file
                if ($testRun==0 && !$keepSource && $this->oc['SourcePot\Datapool\Foundation\Queue']->idStoreHasId($callingElement['EntryId'],$doneId) && !$this->oc['SourcePot\Datapool\Foundation\Queue']->idStoreHasId($callingElement['EntryId'],$failedId)){
                    $this->oc['SourcePot\Datapool\Foundation\Database']->deleteEntries(['Source'=>$sourceEntry['Source'],'EntryId'=>$sourceEntry['EntryId']],TRUE);
                    // a new spreadsheet with the same name must not be skipped
                    $this->oc['SourcePot\Datapool\Foundation\Queue']->idStoreRemove($callingElement['EntryId'],$idStoreIds);
                }
            }
        }
        $result['Statistics']=array_merge($this->oc['SourcePot\Datapool\Foundation\Database']->statistic2matrix(),$result['Statistics']??[]);
        $result['Statistics']['Script time']=['Value'=>date('Y-m-d H:i:s')];
        $result['Statistics']['Time consumption [msec]']=['Value'=>round((hrtime(TRUE)-$base['Script start timestamp'])/1000000)];
        return $result;
    }
    
    public function enrichEntries($base,$sourceEntry,$result,$testRun,bool $keepSource=TRUE){
        $this->transfer=['done'=>FALSE,'failed'=>FALSE];
        $params=current($base['getenrichentriesparamshtml'])['Content'];
        $flatSourceEntry=$this->oc['SourcePot\Datapool\Tools\MiscTools']->arr2flat($sourceEntry);
        // get application/publication number
        $applicationPublication='';
        foreach($base['getenrichentriesruleshtml'] as $ruleId=>$rule){
            $rule=$rule['Content'];
            $value=$flatSourceEntry[$rule['Value source']]??'';
            preg_match('/'.$rule['Regex match selector'].'/',$value,$match);
            if (isset($match[$rule['Regex match index']])){
                $applicationPublication.=$match[intval($rule['Regex match index'])];
            }
        }
        // number clean-up
        $applicationPublication=explode('.',$applicationPublication);
        $applicationPublication=array_shift($applicationPublication);
        $applicationPublication=preg_replace('/[\-\s]+/','',$applicationPublication);
        $applicationPublication=str_replace('PI','',$applicationPublication);
        $applicationPublication=str_replace('WE','EP',$applicationPublication);
        // process application/publication
        if (empty($applicationPublication)){
            // empty application
            $result['Applications/publications'][$applicationPublication]=['OK'=>$this->oc['SourcePot\Datapool\Tools\MiscTools']->bool2element(FALSE)];
        } else {
            // application
            $documents=$this->biblio->legal($applicationPublication);
            if (isset($documents['error'])){
                $targetSelector=$base['entryTemplates'][$params['Target on failure']]??[];
                $sourceEntry[$params['Map result values to']][self::ENRICHMENT_KEY]=$documents;
                $targetEntry=$this->transferEntry($sourceEntry,$targetSelector,$testRun,$keepSource);
                // result creation
                if (!isset($result['Sample result (failure)']) || mt_rand(0,100)>90){
                    $result['Sample result (failure)']=$this->oc['SourcePot\Datapool\Tools\MiscTools']->arr2matrix($targetEntry);
                }
                $result['Applications/publications'][$applicationPublication]=['OK'=>$this->oc['SourcePot\Datapool\Tools\MiscTools']->bool2element(empty($documents['error']))];
            } else {
                $targetSelector=$base['entryTemplates'][$params['Target']]??[];
                $lastKey=array_key_last($documents);
                foreach($documents as $key=>$legalArr){
                    if (!empty($targetSelector)){$targetSelector[$params['Map result key to']]=$key;}
                    $sourceEntry[$params['Map result values to']][self::ENRICHMENT_KEY]=$legalArr;
                    // the source incl. attached file is required until the last document is saved
                    $targetEntry=$this->transferEntry($sourceEntry,$targetSelector,$testRun,$keepSource || $key!==$lastKey || $this->transfer['failed']);
                    // result creation
                    if (!isset($result['Sample result (success)']) || mt_rand(0,100)>90){
                        $result['Sample result (success)']=$this->oc['SourcePot\Datapool\Tools\MiscTools']->arr2matrix($targetEntry);
                    }
                    $result['Applications/publications'][$applicationPublication]['OK']=(isset($result['Applications/publications'][$applicationPublication]['OK']))?($result['Applications/publications'][$applicationPublication]['OK'].' | '.$key):$key;
                }
            }
        }
        return $result;
    }

    private function transferEntry(array $sourceEntry,array $targetSelector,$testRun,bool $keepSource):array
    {
        // errors are logged by the called method
        $targetEntry=$this->oc['SourcePot\Datapool\Foundation\Database']->moveEntryOverwriteTarget($sourceEntry,$targetSelector,TRUE,$testRun,$keepSource);
        $context=$targetEntry['moveEntryOverwriteTarget']??['saveError'=>TRUE];
        $failed=!empty($context['fileError']) || !empty($context['saveError']) || !empty($context['noWriteAccess']);
        $this->transfer[$failed?'failed':'done']=TRUE;
        return $targetEntry;
    }

    private function renewAccessToken($credentials):array
    {
        $ops=new \SourcePot\OPS\ops($credentials['appName'],$credentials['consumerKey'],$credentials['consumerSecretKey']);
        return $ops->renewAccessToken();
    }
}
?>