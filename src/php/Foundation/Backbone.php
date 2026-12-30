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

class Backbone{

    // external sources added to the Content-Security-Policy header, see Root::sendHeader()
    public const CSP_SOURCES=[
        'img-src'=>[
            'https://tile.openstreetmap.org',
            'https://unpkg.com/leaflet@1.9.4/dist/images/',
        ],
        'frame-src'=>[
            'https://www.openstreetmap.org/',
        ],
        'style-src-elem'=>[
            'https://cdn.jsdelivr.net/npm/pannellum@2.5.6/build/pannellum.css',
        ],
        'script-src'=>[],
    ];

    // external libraries added to the page header
    private const EXTERNAL_HEADER_FILES=[
        'leaflet css'=>[
            'tag'=>'link',
            'rel'=>'stylesheet',
            'href'=>'https://unpkg.com/leaflet@1.9.4/dist/leaflet.css',
            'integrity'=>'sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=',
            'crossorigin'=>''
        ],
        'leaflet js'=>[
            'tag'=>'script',
            'src'=>'https://unpkg.com/leaflet@1.9.4/dist/leaflet.js',
            'integrity'=>'sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=',
            'element-content'=>'',
            'crossorigin'=>''
        ],
        'pannellum css'=>[
            'tag'=>'link',
            'rel'=>'stylesheet',
            'href'=>"https://cdn.jsdelivr.net/npm/pannellum@2.5.6/build/pannellum.css",
            'crossorigin'=>''
        ],
        'pannellum js'=>[
            'tag'=>'script',
            'src'=>'https://cdn.jsdelivr.net/npm/pannellum@2.5.6/build/pannellum.js',
            'element-content'=>'',
            'crossorigin'=>''
        ],
    ];

    private const DEFAULT_STYLESHEET='main';

    private const HEADER_FILES_TEMPLATES=[
        'ico'=>['tag'=>'link','rel'=>'shortcut icon','srcAttr'=>'href'],
        'css'=>['tag'=>'link','type'=>'text/css','rel'=>'stylesheet','srcAttr'=>'href'],
        'js'=>['tag'=>'script','element-content'=>'','srcAttr'=>'src'],
    ];
    
    private $oc=[];

    private $webPageStyleSheet=self::DEFAULT_STYLESHEET;
    
    private $settings=[
        'charset'=>'utf-8',
        'pageTitle'=>'Datapool',
        'metaViewport'=>'width=device-width, initial-scale=1',
        'metaDescription'=>'Light weight web application',
        'metaRobots'=>'index',
        'homePageContent'=>'video',
        'logLevel'=>'monitoring',
        'emailWebmaster'=>'admin@datapool.info',
        'emailJob'=>'job@datapool.info',
        'loginForm'=>0,
        'Two-factor authentication'=>0,
        'New users account registration'=>1,
        'Spatie path to Xpdf pdftotext executable'=>'',
    ];
    
    // default settings, which are not part of the settings file yet
    private $missingSettings=[];

    public function __construct(array $oc)
    {
        $this->oc=$oc;
        // get settings asap.
        $settingsFile=$GLOBALS['dirs']['setup'].'Backbone/init.json';
        $settings=$oc['SourcePot\Datapool\Root']->file2arr($settingsFile);
        if (isset($settings['Content'])){
            // saved settings take precedence, the default is used for settings introduced by an update
            $this->missingSettings=array_diff_key($this->settings,$settings['Content']);
            $this->settings=$settings['Content']+$this->missingSettings;
        }
    }

    public function loadOc(array $oc):void
    {
        $this->oc=$oc;
        // initialize page settings
        $settings=['Class'=>__CLASS__,'EntryId'=>'init'];
        $settings['Content']=$this->settings;
        $settings=$this->oc['SourcePot\Datapool\Foundation\Filespace']->entryByIdCreateIfMissing($settings,TRUE);
        $this->settings=$settings['Content'];
        // add missing settings to the existing settings file, the saved values stay unchanged
        if (!empty($this->missingSettings)){
            $this->oc['SourcePot\Datapool\Foundation\Filespace']->updateEntry(['Class'=>__CLASS__,'EntryId'=>'init','Content'=>$this->missingSettings],TRUE);
            $this->missingSettings=[];
        }
    }

    public function init():void
    {
        $this->styleClassSelectorCmdProcessing();
        $webPageStyleSheet=$this->oc['SourcePot\Datapool\Cookies\Cookies']->getSettingsCookieValue('Web page style');
        if (is_string($webPageStyleSheet) && isset($this->getStyleSheets()[$webPageStyleSheet])){
            $this->webPageStyleSheet=$webPageStyleSheet;
        }
        // add placeholder
        $this->oc['SourcePot\Datapool\Root']->addPlaceholder('{{pageTitle}}',$this->settings['pageTitle']);
        $this->oc['SourcePot\Datapool\Root']->addPlaceholder('{{TIMEZONE-USER}}',\SourcePot\Datapool\Root::getUserTimezone());
    }
    
    public function getSettings($key=FALSE)
    {
        if (empty($key)){
            return $this->settings;
        } else if (isset($this->settings[$key])){
            return $this->settings[$key];
        } else {
            return FALSE;
        }
    }

    public function addHtmlPageBackbone(array $arr):array
    {
        $userLocationHook=$this->oc['SourcePot\Datapool\Tools\GeoTools']->updateUserLocationHook();
        $lngCode=$this->oc['SourcePot\Datapool\Foundation\Dictionary']->getLanguageCode();
        $formId=md5($this->settings['pageTitle']);
        $arr['toReplace']=[
            '{{head}}'=>'',
            '{{body}}'=>'',
            '{{bgMedia}}'=>'',
            '{{content}}'=>'Page content is missing...',
            '{{firstMenuBar}}'=>'',
            '{{firstMenuBarExt}}'=>'',
            '{{secondMenuBar}}'=>'',
            '{{explorer}}'=>'',
        ];
        $arr['page html']='';
        $arr['page html'].="<!DOCTYPE html>".PHP_EOL;
        $arr['page html'].='<html lang="'.$lngCode.'">'.PHP_EOL;
        // page header
        $arr['page html'].='<head>'.PHP_EOL;
        $arr['page html'].='<meta charset="'.htmlspecialchars($this->settings['charset'],ENT_QUOTES,'UTF-8').'">'.PHP_EOL;
        $arr['page html'].='<meta name="viewport" content="'.htmlspecialchars($this->settings['metaViewport'],ENT_QUOTES,'UTF-8').'">'.PHP_EOL;
        $arr['page html'].='<meta name="description" content="'.htmlspecialchars($this->settings['metaDescription'],ENT_QUOTES,'UTF-8').'">'.PHP_EOL;
        $arr['page html'].='<meta name="robots" content="'.htmlspecialchars($this->settings['metaRobots'],ENT_QUOTES,'UTF-8').'">'.PHP_EOL;
        $arr['page html'].='<meta name="referrer" content="strict-origin-when-cross-origin"/>'.PHP_EOL;
        $arr['page html'].='<title>'.htmlspecialchars($this->settings['pageTitle'],ENT_QUOTES,'UTF-8').'</title>'.PHP_EOL;
        $arr['page html'].='{{head}}'.PHP_EOL;
        $arr['page html'].='</head>'.PHP_EOL;
        // page body
        $arr['page html'].='<body>'.PHP_EOL;
        $arr['page html'].='{{bgMedia}}'.PHP_EOL;
        $arr['page html'].='<form name="'.$formId.'" id="'.$formId.'" method="post" enctype="multipart/form-data">'.PHP_EOL;
        $arr['page html'].='<button id="page-refresh" style="display:none;">°</button>'.PHP_EOL;
        $arr['page html'].='<button id="js-refresh" style="display:none;">°</button>'.PHP_EOL;
        $arr['page html'].='{{body}}'.PHP_EOL;
        $arr['page html'].='</form>'.PHP_EOL;
        $arr['page html'].=$userLocationHook['html'].PHP_EOL;
        $arr['page html'].='</body>'.PHP_EOL;
        $arr['page html'].="</html>";
        return $arr;
    }

    public function addHtmlPageHeader(array $arr):array
    {
        $headerFiles=[];
        $jQueryImport='';
        $jQueryUIImport='';
        $arr['toReplace']['{{head}}']=$arr['toReplace']['{{head}}']??'';
        $wwwMediaFiles=scandir($GLOBALS['relDirs']['media']);
        sort($wwwMediaFiles);
        foreach($wwwMediaFiles as $wwwMediaFile){
            $fileName=$GLOBALS['relDirs']['media'].'/'.$wwwMediaFile;
            $fileArr=pathinfo($fileName);
            $fileArr['extension']=$fileArr['extension']??'';
            // only css, js and ico files
            if (!isset(self::HEADER_FILES_TEMPLATES[$fileArr['extension']])){
                continue;
            }
            if ($fileArr['extension']==='css' && strpos($fileArr['filename'],'main')===0 && $fileArr['filename']!==$this->webPageStyleSheet){
                continue;
            }
            // add file to header
            $elArr=self::HEADER_FILES_TEMPLATES[$fileArr['extension']];
            $elArr[$elArr['srcAttr']]=$fileName;
            unset($elArr['srcAttr']);
            if (strpos($fileName,'jquery-ui')!==FALSE){
                $jQueryUIImport.=$this->oc['SourcePot\Datapool\Foundation\Element']->element($elArr).PHP_EOL;
            } else if (strpos($fileName,'jquery')!==FALSE){
                $jQueryImport.=$this->oc['SourcePot\Datapool\Foundation\Element']->element($elArr).PHP_EOL;
            } else {
                $arr['toReplace']['{{head}}'].=$this->oc['SourcePot\Datapool\Foundation\Element']->element($elArr).PHP_EOL;
            }
            // document header files
            $headerFiles[$fileArr['extension']][]=$fileArr['filename'];
        }
        $arr['toReplace']['{{head}}']=$jQueryImport.$jQueryUIImport.$arr['toReplace']['{{head}}'];
        // external libraries
        foreach(self::EXTERNAL_HEADER_FILES as $element){
            $arr['toReplace']['{{head}}'].=$this->oc['SourcePot\Datapool\Foundation\Element']->element($element);
        }
        // documentation of header files
        if (empty($headerFiles['ico'])){
            $this->oc['logger']->log('notice','No *.ico file added to the web page header. Please add an *.ico file to /src/www/media/.',$headerFiles);
        }
        return $arr;
    }

    public function addHtmlPageBody(array $arr):array
    {
        $arr['toReplace']['{{body}}'].='{{firstMenuBar}}'.PHP_EOL;
        $arr['toReplace']['{{body}}'].='{{secondMenuBar}}'.PHP_EOL;
        // main
        $arr['toReplace']['{{bottomArticle}}']='<article style="width:100vw;height:100px;border:none;"></article>';
        $main='<div id="top-filler"></div>'.PHP_EOL.'{{explorer}}'.PHP_EOL.'{{content}}'.PHP_EOL.'{{bottomArticle}}'.PHP_EOL;
        $arr['toReplace']['{{body}}'].=$this->oc['SourcePot\Datapool\Foundation\Element']->element(['tag'=>'main','element-content'=>$main,'keep-element-content'=>TRUE]).PHP_EOL;
        // end of page        
        $arr['toReplace']['{{body}}'].=$this->oc['SourcePot\Datapool\Foundation\Logger']->getMyLogs().PHP_EOL;
        $arr['toReplace']['{{body}}'].=$this->oc['SourcePot\Datapool\Foundation\Element']->element(['tag'=>'a','href'=>'./index.php?category=Cookies','element-content'=>'Cookies','class'=>'cookies']).PHP_EOL;
        $arr['toReplace']['{{body}}'].='<div id="overlay" style="display:none;"></div><div id="overlay-image-container" style="display:none;"></div>'.PHP_EOL;
        $elArr=['tag'=>'script','element-content'=>'jQuery("article").hide();','keep-element-content'=>TRUE];
        $arr['toReplace']['{{body}}'].=$this->oc['SourcePot\Datapool\Foundation\Element']->element($elArr).PHP_EOL;
        $arr=$this->oc['SourcePot\Datapool\Foundation\Menu']->menu($arr);
        return $arr;
    }
    
    public function finalizePage(array $arr):array
    {
        // replace page sceleton placeholders
        foreach($arr['toReplace'] as $needle=>$replacement){
            $arr['page html']=strtr($arr['page html'],[$needle=>$replacement]);
        }
        $arr['page html']=preg_replace('/{{[a-zA-Z]+}}/','',$arr['page html']);
        return $arr;
    }

    /**
    * Returns the available page stylesheets "main*.css" in the media folder, e.g. ['main'=>'main.css','main_dark'=>'main_dark.css']
    */
    private function getStyleSheets():array
    {
        $styleSheets=[];
        foreach(glob($GLOBALS['relDirs']['media'].'/main*.css') as $file){
            $styleSheets[pathinfo($file,PATHINFO_FILENAME)]=basename($file);
        }
        ksort($styleSheets);
        return $styleSheets;
    }

    private function styleClassSelectorCmdProcessing():void
    {
        $formData=$this->oc['SourcePot\Datapool\Foundation\Element']->formProcessing(__CLASS__,'styleClassSelector');
        $webPageStyleSheet=$formData['val']['webPageStyleSheet']??NULL;
        if (isset($formData['cmd']['set']) && is_string($webPageStyleSheet) && isset($this->getStyleSheets()[$webPageStyleSheet])){
            $this->oc['SourcePot\Datapool\Cookies\Cookies']->setSettingsCookie('Web page style',$webPageStyleSheet);
        }
    }

    public function styleClassSelector(array $arr):string
    {
        $select=['callingClass'=>__CLASS__,'callingFunction'=>__FUNCTION__,'key'=>['webPageStyleSheet'],'excontainer'=>TRUE];
        $select['selected']=$this->webPageStyleSheet;
        $select['options']=$this->getStyleSheets();
        $html=$this->oc['SourcePot\Datapool\Tools\HTMLbuilder']->select($select);
        $html.=$this->oc['SourcePot\Datapool\Foundation\Element']->element(['tag'=>'input','type'=>'submit','value'=>'Save','key'=>['set'],'callingClass'=>__CLASS__,'callingFunction'=>__FUNCTION__,'excontainer'=>TRUE]);
        return $html;
    }

}
?>