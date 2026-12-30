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

require_once($GLOBALS['dirs']['src'].'fpdf/fpdf.php');
require_once($GLOBALS['dirs']['php'].'Tools/ondemand/PdfDoc.php');

class PdfEntries implements \SourcePot\Datapool\Interfaces\Processor{
    
    private $oc=[];

    private const CONTENT_STRUCTURE_PARAMS=[
        'Logo source'=>['method'=>'canvasElementSelect','excontainer'=>TRUE],
        'Target'=>['method'=>'canvasElementSelect','excontainer'=>TRUE],
        'Paper'=>['method'=>'select','value'=>'','excontainer'=>TRUE,'options'=>[]],
        'Orientation'=>['method'=>'select','excontainer'=>TRUE,'value'=>'','options'=>[]],
        'Top margin [mm]'=>['method'=>'element','tag'=>'input','type'=>'number','value'=>20,'excontainer'=>TRUE],
        'Bottom margin [mm]'=>['method'=>'element','tag'=>'input','type'=>'number','value'=>20,'excontainer'=>TRUE],
    ];

    private const CONTENT_STRUCTURE_PLACEHOLDER=[
        'source'=>['method'=>'keySelect','value'=>'Name','addSourceValueColumn'=>TRUE,'excontainer'=>TRUE],
        'placeholder'=>['method'=>'element','tag'=>'input','type'=>'text','value'=>'[[Name]]','excontainer'=>TRUE],
    ];

    private const CONTENT_STRUCTURE_RULES=[
        'type'=>['method'=>'select','value'=>'','options'=>self::CONTENT_TYPES,'excontainer'=>TRUE],
        'text'=>['method'=>'element','tag'=>'textarea','element-content'=>'','keep-element-content'=>TRUE,'excontainer'=>TRUE],
        'x-pos [mm]'=>['method'=>'element','tag'=>'input','type'=>'number','value'=>30,'style'=>['width'=>'50px'],'title'=>'Negative values set distance in mm from the right edge, from the left edge otherwise','excontainer'=>TRUE],
        'y-pos [mm]'=>['method'=>'element','tag'=>'input','type'=>'number','value'=>30,'style'=>['width'=>'50px'],'title'=>'Negative values set distance in mm from the bottom edge, from the top edge otherwise','excontainer'=>TRUE],
        'width [mm]'=>['method'=>'element','tag'=>'input','type'=>'number','value'=>30,'style'=>['width'=>'50px'],'excontainer'=>TRUE],
        'height [mm]'=>['method'=>'element','tag'=>'input','type'=>'number','value'=>10,'style'=>['width'=>'50px'],'excontainer'=>TRUE],
        'font'=>['method'=>'select','value'=>'','options'=>self::FONTS,'excontainer'=>TRUE],
        'fontSize'=>['method'=>'element','tag'=>'input','type'=>'number','value'=>12,'style'=>['width'=>'50px'],'excontainer'=>TRUE],
        'fontStyle'=>['method'=>'select','value'=>'','options'=>self::FONT_STYLES,'excontainer'=>TRUE],
        'alignment'=>['method'=>'select','value'=>'J','options'=>self::ALIGNMENTS,'excontainer'=>TRUE],
    ];

    private $sampleTargetFile='';
    
    private $entryTable='';
    private $entryTemplate=[
        'Read'=>['type'=>'SMALLINT UNSIGNED','value'=>'ALL_MEMBER_R','Description'=>'This is the entry specific Read access setting. It is a bit-array.'],
        'Write'=>['type'=>'SMALLINT UNSIGNED','value'=>'ALL_CONTENTADMIN_R','Description'=>'This is the entry specific Read access setting. It is a bit-array.'],
    ];

    private $paper=[
        'a4'=>'A4',
        'a3'=>'A3',
        'a5'=>'A5',
        'a6'=>'A6',
    ];
    
    private const CONTENT_TYPES=[
        'content'=>'Page content',
        'header'=>'Page header',
        'footer'=>'Page footer',
    ];
    
    private const ALIGNMENTS=[
        'L'=>'start',
        'C'=>'center',
        'R'=>'end',
        'J'=>'justify'
    ];
    
    private const FONT_STYLES=[
        ''=>'normal',
        'B'=>'bold',
        'I'=>'italic',
        'U'=>'underline'
    ];
    
    private const FONTS=[
        'Arial'=>'Arial, Helvetica, sans-serif',
        'Courier'=>'Courier New',
        'Times'=>'"Times New Roman", Times, serif',
        'Symbol'=>'Symbol, sans-serif;',
        'ZapfDingbats'=>"Wingdings, 'Zapf Dingbats', sans-serif",
    ];

    private const ORIENTATIONS=[
        'P'=>'Portrait',
        'L'=>'Landscape'
    ];
    
    private $pageSettings=[];
    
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
        $this->pageSettings=$this->oc['SourcePot\Datapool\Foundation\Backbone']->getSettings();
        // get sample target file
        $this->sampleTargetFile=$this->oc['SourcePot\Datapool\Foundation\Filespace']->getTmpDir().'PdfEntries.pdf';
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
                'run'=>$this->runPdfEntries($callingElement,$testRunOnly=FALSE),
                'test'=>$this->runPdfEntries($callingElement,$testRunOnly=TRUE),
                'widget'=>$this->getPdfEntriesWidget($callingElement),
                'settings'=>$this->getPdfEntriesSettings($callingElement),
                'info'=>$this->getPdfEntriesInfo($callingElement),
            };
        }
    }

    private function getPdfEntriesWidget(array $callingElement):string
    {
        $html=$this->oc['SourcePot\Datapool\Foundation\Container']->container('PDF creation','generic',$callingElement,['method'=>'getPdfEntriesWidgetHtml','classWithNamespace'=>__CLASS__],[]);
        return $html;
    }

    private function getPdfEntriesInfo(array $callingElement):string
    {
        $matrix=['Please note:'=>['Placeholder'=>'To add a logo, select a cnavs-element with an image entry present (.png or .jpeg). The placeholder [[logo]] should only be used on its own, not within a continuous text.']];
        $matrix['Logo']=['Placeholder'=>'[[logo]]'];
        $matrix['Page number']=['Placeholder'=>'[[pageNumber]]'];
        $matrix['Page count']=['Placeholder'=>'[[pageCount]]'];
        $html=$this->oc['SourcePot\Datapool\Tools\HTMLbuilder']->table(['matrix'=>$matrix,'hideHeader'=>FALSE,'hideKeys'=>FALSE,'keep-element-content'=>TRUE,'caption'=>'Info']);
        $html=$this->oc['SourcePot\Datapool\Tools\HTMLbuilder']->app(['html'=>$html,'icon'=>'Info & Predefined placeholder']);
        return $html;
    }

    private function getLogo(array $callingElement):string|bool
    {
        $params=$this->oc['SourcePot\Datapool\Foundation\DataExplorer']->callingElement2settings(__CLASS__,__FUNCTION__,$callingElement,[]);
        $params=current($params['pdfparams'])['Content'];
        $logoCanvasElement=['Source'=>$this->oc['SourcePot\Datapool\Foundation\DataExplorer']->getEntryTable(),'EntryId'=>$params['Logo source']];
        $logoCanvasElement=$this->oc['SourcePot\Datapool\Foundation\Database']->hasEntry($logoCanvasElement,TRUE);
        $logoEntrySelector=$logoCanvasElement['Content']['Selector'];
        $logoEntry=$this->oc['SourcePot\Datapool\Foundation\Database']->hasEntry($logoEntrySelector,TRUE);
        $entryFile=$this->oc['SourcePot\Datapool\Foundation\Filespace']->selector2file($logoEntry?:[]);
        if (!is_file($entryFile)){return FALSE;}
        if (strpos($logoEntry['Params']['File']['MIME-Type']??'','jpeg')!==FALSE || strpos($logoEntry['Params']['File']['MIME-Type']??'','png')!==FALSE){
            $logoFile=$this->oc['SourcePot\Datapool\Foundation\Filespace']->getPrivatTmpDir().$logoEntry['EntryId'].'.'.$logoEntry['Params']['File']['Extension'];
            $this->oc['SourcePot\Datapool\Foundation\Filespace']->tryCopy($entryFile,$logoFile);
            return $logoFile;
        } else {
            return FALSE;
        }
    }
       
    public function getPdfEntriesWidgetHtml(array $arr):array
    {
        if (!isset($arr['html'])){$arr['html']='';}
        // command processing
        $result=[];
        $formData=$this->oc['SourcePot\Datapool\Foundation\Element']->formProcessing(__CLASS__,__FUNCTION__);
        if (isset($formData['cmd']['run'])){
            $result=$this->runPdfEntries($arr['selector'],FALSE);
        } else if (isset($formData['cmd']['test'])){
            $result=$this->runPdfEntries($arr['selector'],TRUE);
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
        $arr['html'].=$this->oc['SourcePot\Datapool\Tools\HTMLbuilder']->table(['matrix'=>$matrix,'style'=>'clear:left;','hideHeader'=>TRUE,'hideKeys'=>TRUE,'keep-element-content'=>TRUE,'caption'=>'PDF widget']);
        foreach($result as $caption=>$matrix){
            $appArr=['html'=>$this->oc['SourcePot\Datapool\Tools\HTMLbuilder']->table(['matrix'=>$matrix,'hideHeader'=>FALSE,'hideKeys'=>FALSE,'keep-element-content'=>TRUE,'caption'=>$caption])];
            $appArr['icon']=$caption;
            //if ($caption==='Copying results'){$appArr['open']=TRUE;}
            $arr['html'].=$this->oc['SourcePot\Datapool\Tools\HTMLbuilder']->app($appArr);
        }
        $arr=$this->pdfPreview($arr);
        $arr['wrapperSettings']=['style'=>['width'=>'fit-content']];
        return $arr;
    }


    private function getPdfEntriesSettings(array $callingElement):string
    {
        $html='';
        if ($this->oc['SourcePot\Datapool\Foundation\Access']->isContentAdmin()){
            $html.=$this->oc['SourcePot\Datapool\Foundation\Container']->container('PDF entries settings','generic',$callingElement,['method'=>'getPdfEntriesSettingsHtml','classWithNamespace'=>__CLASS__],[]);
        }
        return $html;
    }
    
    public function getPdfEntriesSettingsHtml(array $arr):array
    {
        if (!isset($arr['html'])){$arr['html']='';}
        $arr['html'].=$this->pdfParams($arr['selector']);
        $arr['html'].=$this->pdfPlaceholder($arr['selector']);
        $arr['html'].=$this->pdfRules($arr['selector']);
        return $arr;
    }

    private function pdfParams(array $callingElement):string
    {
        // build content structure
        $contentStructure=self::CONTENT_STRUCTURE_PARAMS;
        $contentStructure['Paper']['value']=key($this->paper);
        $contentStructure['Paper']['options']=$this->paper;
        $contentStructure['Orientation']['value']=key(self::ORIENTATIONS);
        $contentStructure['Orientation']['options']=self::ORIENTATIONS;
        $contentStructure=$this->oc['SourcePot\Datapool\Foundation\DataExplorer']->finalizeContentStructure($contentStructure,$callingElement);
        // get calling element and add content structure
        $arr=$this->oc['SourcePot\Datapool\Foundation\DataExplorer']->callingElement2arr(__CLASS__,__FUNCTION__,$callingElement,TRUE);
        $arr['contentStructure']=$contentStructure;
        $arr['caption']='PDF control';
        $arr['noBtns']=TRUE;
        $row=$this->oc['SourcePot\Datapool\Tools\HTMLbuilder']->entry2row($arr);
        return $this->oc['SourcePot\Datapool\Tools\HTMLbuilder']->table(['matrix'=>['Parameter'=>$row],'style'=>'clear:left;','hideHeader'=>FALSE,'hideKeys'=>TRUE,'keep-element-content'=>TRUE,'caption'=>$arr['caption']]);
    }
    
    private function pdfPlaceholder(array $callingElement):string
    {
        // build content structure
        $contentStructure=self::CONTENT_STRUCTURE_PLACEHOLDER;
        $contentStructure=$this->oc['SourcePot\Datapool\Foundation\DataExplorer']->finalizeContentStructure($contentStructure,$callingElement);
        // get calling element and add content structure
        $arr=$this->oc['SourcePot\Datapool\Foundation\DataExplorer']->callingElement2arr(__CLASS__,__FUNCTION__,$callingElement,TRUE);
        $arr['contentStructure']=$contentStructure;
        $arr['caption']='Mapping to placeholder';
        $html=$this->oc['SourcePot\Datapool\Tools\HTMLbuilder']->entryListEditor($arr);
        return $html;
    }

    private function pdfRules(array $callingElement):string
    {
        // build content structure
        $contentStructure=self::CONTENT_STRUCTURE_RULES;
        $contentStructure=$this->oc['SourcePot\Datapool\Foundation\DataExplorer']->finalizeContentStructure($contentStructure,$callingElement);
        // get calling element and add content structure
        $arr=$this->oc['SourcePot\Datapool\Foundation\DataExplorer']->callingElement2arr(__CLASS__,__FUNCTION__,$callingElement,TRUE);
        $arr['contentStructure']=$contentStructure;
        $arr['caption']='Content rules';
        $html=$this->oc['SourcePot\Datapool\Tools\HTMLbuilder']->entryListEditor($arr);
        return $html;
    }
    
    public function pdfPreview(array $arr):array
    {
        $arr['html']=$arr['html']??'';
        $arr['selector']['Params']['TmpFile']['Source']=$this->sampleTargetFile;
        $arr['selector']['Params']['TmpFile']['MIME-Type']='application/pdf';
        $arr['selector']['Params']['File']['Nme']=$arr['selector']['Name'];
        if (is_file($arr['selector']['Params']['TmpFile']['Source'])){
            $arr=$this->oc['SourcePot\Datapool\Tools\MediaTools']->getPreview($arr);
        } else {
            $arr['html'].='<p>Preview document missing.<br/>Preview document will be created ob "Test" or "Run" with at least one valid entry.</p>';
        }
        return $arr;    
    }
    
    private function runPdfEntries(array $callingElement,bool $testRun=FALSE):array
    {
        $settings=['pdfparams'=>[],'pdfplaceholder'=>[],'pdfrules'=>[]];
        $settings=$this->oc['SourcePot\Datapool\Foundation\DataExplorer']->callingElement2settings(__CLASS__,__FUNCTION__,$callingElement,$settings);
        // loop through source entries and parse these entries
        // entries are always moved, i.e. the time limit is always active
        $result=$this->oc['SourcePot\Datapool\Foundation\DataExplorer']->initProcessorResult(__CLASS__,$testRun);
        if (is_file($this->sampleTargetFile)){
            unlink($this->sampleTargetFile);
        }
        // loop through entries
        foreach($this->oc['SourcePot\Datapool\Foundation\Database']->entryIterator($callingElement['Content']['Selector'],TRUE) as $sourceEntry){
            $result=$this->oc['SourcePot\Datapool\Foundation\DataExplorer']->updateProcessorResult($result,$sourceEntry);
            if ($result['cntr']['timeLimitReached']){
                break;
            } else if (!$result['cntr']['isSkipRow']){
                $result=$this->pdfEntry($settings,$sourceEntry,$result,$testRun,$callingElement);
            }
        }
        return $this->oc['SourcePot\Datapool\Foundation\DataExplorer']->finalizeProcessorResult($result);
    }
    
    private function pdfEntry(array $settings,array $sourceEntry,array $result,bool $testRun,$callingElement):array
    {
        $params=current($settings['pdfparams']);
        // create the pdf first, the source entry must not be moved if this fails
        try{
            $pdfContent=$this->getPdfContent($settings,$sourceEntry,$callingElement);
        } catch(\Throwable $e){
            $result['Statistics']['Entries moved (failure)']['Value']++;
            $this->oc['logger']->log('warning','"{class}&rarr;{function}()": creating the pdf for entry "{name}" failed, the entry was not moved: "{error}"',['class'=>__CLASS__,'function'=>__FUNCTION__,'name'=>$sourceEntry['Name'],'error'=>$e->getMessage()]);
            return $result;
        }
        if ($testRun){
            file_put_contents($this->sampleTargetFile,$pdfContent);
            $result['Statistics']['Entries moved (success)']['Value']++;
            return $result;
        }
        // move entry, errors are logged by the called method
        $targetEntry=$this->oc['SourcePot\Datapool\Foundation\Database']->moveEntryOverwriteTarget($sourceEntry,$settings['entryTemplates'][$params['Content']['Target']]??[],TRUE);
        $moveContext=$targetEntry['moveEntryOverwriteTarget']??['saveError'=>TRUE];
        if (!empty($moveContext['fileError']) || !empty($moveContext['saveError']) || !empty($moveContext['noWriteAccess'])){
            $result['Statistics']['Entries moved (failure)']['Value']++;
            return $result;
        }
        $targetFile=$this->oc['SourcePot\Datapool\Foundation\Filespace']->selector2file($targetEntry);
        file_put_contents($targetFile,$pdfContent);
        clearstatcache();
        // pdf file data
        $targetEntry['Params']['File']=[];
        $targetEntry['Params']['File']['Uploaded']=$this->oc['SourcePot\Datapool\Tools\MiscTools']->getDateTime();
        $targetEntry['Params']['File']['Size']=filesize($targetFile);
        $targetEntry['Params']['File']['Name']=preg_replace('/[^0-9a-zA-Z]/','_',$targetEntry['Name']);
        $targetEntry['Params']['File']['Extension']='pdf';
        $targetEntry['Params']['File']['MIME-Type']='application/pdf';
        $this->oc['SourcePot\Datapool\Foundation\Database']->updateEntry($targetEntry,TRUE);
        $result['Statistics']['Entries moved (success)']['Value']++;
        return $result;
    }

    private function getPdfContent(array $settings,array $sourceEntry,array $callingElement):string
    {
        $params=current($settings['pdfparams']);
        // process rules
        $pageContent=['header'=>[],'content'=>[],'footer'=>[]];
        $flatSourceEntry=$this->oc['SourcePot\Datapool\Tools\MiscTools']->arr2flat($sourceEntry);
        foreach($settings['pdfrules'] as $ruleId=>$rule){
            if ($rule['Content']['text']==='[[logo]]'){
                $rule['Content']['[[logo]]']=$this->getLogo($callingElement);
            } else {
                foreach($settings['pdfplaceholder'] as $placeholderId=>$placeholder){
                    $placeholderKey=$placeholder['Content']['source'];
                    $placeholderNeedle=$placeholder['Content']['placeholder'];
                    $rule['Content']['text']=str_replace($placeholderNeedle,strval($flatSourceEntry[$placeholderKey]??''),$rule['Content']['text']);
                }
            }
            $pageContent[$rule['Content']['type']][$ruleId]=$rule['Content'];
        }
        // create pdf
        $pdf= new \SourcePot\Datapool\Tools\PdfDoc($params['Content']['Orientation'],'mm',$params['Content']['Paper']);
        $pdf->SetAuthor($this->pageSettings['pageTitle'],TRUE);
        $pdf->SetTopMargin($params['Content']['Top margin [mm]']);
        $pdf->SetAutoPageBreak(TRUE,$params['Content']['Bottom margin [mm]']);
        $pdf->setHeader($pageContent['header']);
        $pdf->setFooter($pageContent['footer']);
        $pdf->AliasNbPages('[[pageCount]]');
        $pdf->AddPage();
        foreach($pageContent['content'] as $ruleId=>$rule){
            if ($rule['text']==='[[logo]]'){
                if (!empty($rule['[[logo]]'])){
                    $pdf->Image($rule['[[logo]]'],$rule['x-pos [mm]'],$rule['y-pos [mm]'],$rule['width [mm]'],$rule['height [mm]']);
                }
            } else {
                $pdf->SetFont($rule['font'],$rule['fontStyle'],$rule['fontSize']);
                $pdf->SetXY($rule['x-pos [mm]'],$rule['y-pos [mm]']);
                $rule['text']=\SourcePot\Datapool\Tools\PdfDoc::utf8ToPdf(strval($rule['text']));
                $rule['text']=preg_replace('/{{[^{}]+}}/','',$rule['text']);
                $pdf->MultiCell($rule['width [mm]'],$rule['height [mm]'],$rule['text'],0,$rule['alignment']);
            }
        }
        return $pdf->Output('S');
    }
    
}
?>