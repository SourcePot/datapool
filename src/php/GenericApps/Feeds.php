<?php
/*
* This file is part of the Datapool CMS package.
* @package Datapool
* @author Carsten Wallenhauer <admin@datapool.info>
* @copyright 2023 to today Carsten Wallenhauer
* @license https://www.gnu.org/licenses/agpl-3.0.html AGPL-v3
*/
declare(strict_types=1);

namespace SourcePot\Datapool\GenericApps;

class Feeds implements \SourcePot\Datapool\Interfaces\Job,\SourcePot\Datapool\Interfaces\App,\SourcePot\Datapool\Interfaces\Receiver,\SourcePot\Datapool\Interfaces\HomeApp,\SourcePot\Datapool\Interfaces\Haystack{
    
    private const APP_ACCESS='ALL_MEMBER_R';

    private const FEED_TIMEOUT=60;          // seconds
    private const MEDIA_MAX_SIZE=52428800;  // 50 MB
    private const MEDIA_TIMEOUT=30;         // seconds
    private const MEDIA_MAX_REDIRECTS=5;

    private const SECTIONS=[
        // German
        'DE - Aktuelles'=>'DE - Aktuelles',
        'DE - Politik'=>'DE - Politik',
        'DE - Wirtschaft'=>'DE - Wirtschaft',
        'DE - Technologie'=>'DE - Technologie',
        'DE - Computer'=>'DE - Computer',
        'DE - Computersicherheit'=>'DE - Computersicherheit',
        'DE - Wissenschaft'=>'DE - Wissenschaft',
        'DE - Wetter'=>'DE - Wetter',
        'DE - Tourismus'=>'DE - Tourismus',
        'DE - Filme, Musik'=>'DE - Filme, Musik',
        'DE - Kunst'=>'DE - Kunst',
        'DE - Natur'=>'DE - Natur',
        // English
        'EN - News'=>'EN - News',
        'EN - Politics'=>'EN - Politics',
        'EN - Economy'=>'EN - Economy',
        'EN - Technology'=>'EN - Technology',
        'EN - Computer'=>'EN - Computer',
        'EN - Cyber Security'=>'EN - Cyber Security',
        'EN - Science'=>'EN - Science',
        'EN - Weather'=>'EN - Weather',
        'EN - Tourism'=>'EN - Tourism',
        'EN - Movies, Music'=>'EN - Movies Music',
        'EN - Art'=>'EN - Art',
        'EN - Nature'=>'EN - Nature',
        'EN - Culinary'=>'EN - Culinary',
        // Spanish
        'ES - Noticias'=>'ES - Noticias',
        'ES - Política'=>'ES - Política',
        'ES - Economía'=>'ES - Economía',
        'ES - Tecnología'=>'ES - Tecnología',
        'ES - Informática'=>'ES - Informática',
        'ES - Ciberseguridad'=>'ES - Ciberseguridad',
        'ES - Ciencia'=>'ES - Ciencia',
        'ES - Tiempo'=>'ES - Tiempo',
        'ES - Turismo'=>'ES - Turismo',
        'ES - Películas Música'=>'ES - Películas Música',
        'ES - Arte'=>'ES - Arte',
        'ES - Naturaleza'=>'ES - Naturaleza',
    ];
    
    private const CHANNEL_MAPPING=[
        'lastBuildDate'=>'date','pubDate'=>'date',
        'title'=>'title',
        'link'=>'link',
        'src'=>'src','url'=>'src',
        'description'=>'description',
        'language'=>'language',
    ];
    
    private const ITEM_MAPPING=[
        'published'=>'date','pubDate'=>'date','updated'=>'date',
        'link'=>'link','href'=>'link',
        'src'=>'src','url'=>'src',
        'title'=>'Subject',
        'description'=>'Message','summary'=>'Message',
        'guid'=>'id','id'=>'id',
        'credit'=>'credit','author'=>'credit',
    ];

    private $oc=[];
    
    private $entryTable='';
    private $entryTemplate=[
        'Read'=>['type'=>'SMALLINT UNSIGNED','value'=>'ALL_MEMBER_R','Description'=>'All members can read forum entries'],
        'Write'=>['type'=>'SMALLINT UNSIGNED','value'=>'ALL_CONTENTADMIN_R','Description'=>'All admins can edit forum entries'],
    ];
    
    private $urlSelector=[];
    private $currentUrlEntryContent=[];
    private $mediaClient=NULL;

    public function __construct(array $oc){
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
        $this->urlSelector=['Source'=>$this->oc['SourcePot\Datapool\AdminApps\Settings']->getEntryTable(),'Group'=>'Feeds','Folder'=>'Settings','Name'=>'URL'];
        $this->oc['SourcePot\Datapool\Foundation\Explorer']->getGuideEntry($this->urlSelector);
    }

    private $jobVarsOnError=NULL;

    public function getJobVarsOnError():?array
    {
        return $this->jobVarsOnError;
    }

    public function job(array $vars):array
    {
        if (empty($vars['URLs2do'])){
            $vars['URLs2do']=[];
            foreach($this->oc['SourcePot\Datapool\Foundation\Database']->entryIterator($this->urlSelector,FALSE,'Read','Date',FALSE) as $urlEntry){
                $vars['URLs2do'][$urlEntry['EntryId']]=$urlEntry;
            }
        }
        foreach($vars['URLs2do'] as $key=>$urlsEntry){
            $this->currentUrlEntryContent=$urlsEntry['Content'];
            // if loading the feed fails, it must not block the other feeds
            $this->jobVarsOnError=$vars;
            $this->jobVarsOnError['URLs2do'][$key]=NULL;
            $vars['Feed cache'][$key]=$this->loadFeed($urlsEntry,$vars['Feed cache'][$key]??[]);
            $vars['Feed URL processed']=$urlsEntry['Content']['URL'];
            $vars['html']='<h3>Processed: '.$urlsEntry['Content']['URL'].'</h3>';
            // remove from to do list
            $vars['URLs2do'][$key]=NULL;
            break;
        }
        return $vars;
    }

    public function getEntryTable():string
    {
        return $this->entryTable;
    }
    
    public function getEntryTemplate():array
    {
        return $this->entryTemplate;
    }

    public function unifyEntry(array $feedEntry):array
    {
        return $feedEntry;
    }
    
    public function run(array|bool $arr=TRUE):array
    {
        if ($arr===TRUE){
            return ['Category'=>'Apps','Emoji'=>'&#10057;','Label'=>'Feeds','Read'=>self::APP_ACCESS,'Class'=>__CLASS__];
        } else {
            $arr['toReplace']['{{explorer}}']=$this->oc['SourcePot\Datapool\Foundation\Explorer']->getExplorer(__CLASS__,['addEntry'=>FALSE,'editEntry'=>FALSE,'settingsEntry'=>FALSE,'setRightsEntry'=>FALSE]);
            $selector=$this->oc['SourcePot\Datapool\Tools\NetworkTools']->getPageState(__CLASS__);
            $html='';
            foreach($this->oc['SourcePot\Datapool\Foundation\Database']->entryIterator($selector,FALSE,'Read','Date',FALSE,FALSE,FALSE,['EntryId']) as $entry){
                $html.=$this->oc['SourcePot\Datapool\Foundation\Element']->element(['tag'=>'div','keep-element-content'=>TRUE,'element-content'=>($entry['rowIndex']+1),'function'=>'loadEntry','source'=>$entry['Source'],'entry-id'=>$entry['EntryId'],'class'=>'feeds','style'=>['clear'=>'both']]);
            }
            $arr['toReplace']['{{content}}']=$html;
            return $arr;
        }
    }
    
    public function feedsUrlsWidget(array $arr):array
    {
        $arr['selector']=$this->urlSelector;
        $accessOptions=$this->oc['SourcePot\Datapool\Foundation\Access']->getAccessOptionsStrings();
        $contentStructure=[
            'URL'=>['method'=>'element','tag'=>'input','type'=>'text','value'=>'https://malpedia.caad.fkie.fraunhofer.de/feeds/rss/latest','excontainer'=>TRUE],
            'Section'=>['method'=>'select','excontainer'=>TRUE,'value'=>'EN - News','options'=>self::SECTIONS,'keep-element-content'=>TRUE],
            'Visibility'=>['method'=>'select','excontainer'=>TRUE,'value'=>'ALL_R','options'=>$accessOptions],
        ];
        $arr['contentStructure']=$contentStructure;
        $arr['caption']=$arr['selector']['Folder'];
        $arr['selector']=$this->oc['SourcePot\Datapool\Tools\MiscTools']->addEntryId($arr['selector'],['Source','Group','Folder','Name'],'0','',FALSE);
        $arr['html']=$this->oc['SourcePot\Datapool\Tools\HTMLbuilder']->entryListEditor($arr);
        return $arr;
    
    }

    /**
    * Loads a feed and stores its items. If the server reports that the feed is unchanged, only the lifetime of the stored items is extended.
    * @param array $cache Is the return value of the last call for this feed
    * @return array|null The cache for the next call or NULL if the feed must be loaded completely next time
    */
    private function loadFeed(array $urlEntry,array $cache=[]):?array
    {
        $newCache=NULL;
        $settingsHash=hash('sha256',json_encode([$urlEntry['Content']['URL']??'',$urlEntry['Content']['Section']??'',$urlEntry['Content']['Visibility']??'']));
        $context=['class'=>__CLASS__,'function'=>__FUNCTION__]+$urlEntry['Content'];
        if (empty($urlEntry['Content']['URL'])){
            $this->oc['logger']->log('notice','Function "{class} &rarr; {function}()" failed because the url is empty.',$context);
        } else {
            $client = new \GuzzleHttp\Client();
            try {
                $headers=$this->getConditionalHeaders($cache,$settingsHash);
                $response=$client->request('GET',$urlEntry['Content']['URL'],['connect_timeout'=>10,'timeout'=>self::FEED_TIMEOUT,'headers'=>$headers]);
                if ($headers && $response->getStatusCode()===304){
                    $expires=$this->getItemExpires();
                    $this->oc['SourcePot\Datapool\Foundation\Database']->updateEntries($this->cache2selector($cache),['Expires'=>$expires],TRUE);
                    $cache['Expires']=$expires;
                    return $cache;
                }
                $body=((string)$response->getBody());
                $feed=$this->oc['SourcePot\Datapool\Tools\MiscTools']->xml2arr($body);
                if ($feed){
                    $stored=$this->storeFeed($feed);
                    $validators=['ETag'=>$response->getHeaderLine('ETag'),'Last-Modified'=>$response->getHeaderLine('Last-Modified')];
                    if ($stored && array_filter($validators)){
                        $newCache=$stored+$validators+['settingsHash'=>$settingsHash];
                    }
                }
            } catch (\GuzzleHttp\Exception\RequestException $e) {
                if ($e->hasResponse()) {
                    // Handle HTTP errors
                    $response = $e->getResponse();
                    $context['status_code'] = $response->getStatusCode();
                    $this->oc['logger']->log('warning','Function "{class} &rarr; {function}()" failed with HTTP error {status_code}.',$context);
                } else {
                    // Handle other request errors
                    $context['msg'] = $e->getMessage();
                    $this->oc['logger']->log('warning','Function "{class} &rarr; {function}()" failed with request error: {msg}.',$context);
                }
            } catch (\GuzzleHttp\Exception\GuzzleException $e) {
                // e.g. ConnectException, which is no RequestException
                $context['msg'] = $e->getMessage();
                $this->oc['logger']->log('warning','Function "{class} &rarr; {function}()" failed with connection error: {msg}.',$context);
            }
        }
        return $newCache;
    }

    private function getItemExpires():string
    {
        return $this->oc['SourcePot\Datapool\Tools\MiscTools']->getDateTime('now','PT2H');
    }

    /**
    * @return array Selector for the items stored or extended by the last call, items dropped from the feed earlier have an older Expires date
    */
    private function cache2selector(array $cache):array
    {
        return ['Source'=>$this->entryTable,'Group'=>$cache['Group'],'Folder'=>$cache['Folder'],'Expires>='=>$cache['Expires']];
    }

    /**
    * @return array Request headers asking for the feed only if it has changed. Empty if the settings were changed or the stored items are (almost) expired.
    */
    private function getConditionalHeaders(array $cache,string $settingsHash):array
    {
        if (empty($cache['Group']) || empty($cache['Folder']) || empty($cache['Expires']) || ($cache['settingsHash']??'')!==$settingsHash){
            return [];
        }
        if ($cache['Expires']<=$this->oc['SourcePot\Datapool\Tools\MiscTools']->getDateTime('now','PT5M') || $this->oc['SourcePot\Datapool\Foundation\Database']->getRowCount($this->cache2selector($cache),TRUE)===0){
            return [];
        }
        return array_filter(['If-None-Match'=>$cache['ETag']??'','If-Modified-Since'=>$cache['Last-Modified']??'']);
    }

    /**
    * @return array Group, Folder and Expires of the stored items or an empty array if the feed was not stored completely
    */
    private function storeFeed(array $feed):array
    {
        $context=['class'=>__CLASS__,'function'=>__FUNCTION__,'url'=>$this->currentUrlEntryContent['URL'],'itemCount'=>0,'errors'=>[]];
        // get feed items
        if (isset($feed['channel']['item'])){
            $hasChannelKey=TRUE;
            $items=$feed['channel']['item'];
        } else if (isset($feed['channel']['entry'])){
            $hasChannelKey=TRUE;
            $items=$feed['channel']['entry'];
        } else if (isset($feed['entry'])){
            $hasChannelKey=FALSE;
            $items=$feed['entry'];
        } else if (isset($feed['item'])){
            $hasChannelKey=FALSE;
            $items=$feed['item'];
        } else {
            $this->oc['logger']->log('warning','Function "{class} &rarr; {function}()" feed processing failed, key "channel → item/entry" missing for "{url}".',$context);
            return [];
        }
        // a feed with a single item provides the item itself instead of a list
        if (!empty($items) && (!is_array($items) || !isset($items[0]))){
            $items=[$items];
        }
        // get feed data
        if ($hasChannelKey){
            $feed=$feed['channel'];
        }
        if (isset($feed['entry'])){unset($feed['entry']);}
        if (isset($feed['item'])){unset($feed['item']);}
        $feed=$this->mapArray($feed,self::CHANNEL_MAPPING);
        // create entryTemplate
        $entryTemplate=[
            'Source'=>$this->entryTable,
            'Group'=>$this->currentUrlEntryContent['Section']??'EN - News',
            'Folder'=>$feed['title']??'Title missing',
            'Read'=>$this->currentUrlEntryContent['Visibility'],
            'Write'=>'ALL_CONTENTADMIN_R',
            'Owner'=>'SYSTEM',
            'Content'=>[],
            'Params'=>[
                'Feed'=>[
                    'Language'=>$feed['language']??'en',
                    'Date'=>$this->getFeedDate($feed['date']??'now')['DB_TIMEZONE'],
                    'URL'=>$context['url'],
                    'Description'=>$feed['description']??$feed['title']??'Description missing',
                    'Feed link'=>$feed['link']??'',
                    ],
                'Feed item'=>[],
            ],
            'Expires'=>$this->getItemExpires(),
        ];
        // create entries from items
        $tmpDir=$this->oc['SourcePot\Datapool\Foundation\Filespace']->getTmpDir();
        foreach($items as $item){
            if (!is_array($item)){
                $context['errors'][]='Parsing item failed, item is not an array';
                continue;
            }
            $item=$this->mapArray($item,self::ITEM_MAPPING);
            unset($link,$src);
            if (isset($item['link'])){
                $link=$item['link'];
                unset($item['link']);
            }
            if (isset($item['src'])){
                $src=$item['src'];
                unset($item['src']);
            }
            $entry=$entryTemplate;
            $entry['Content']=$item;
            $entry['Name']=$item['Subject']??mb_substr($item['Message']??$link??'Title missing',0,100);
            if (isset($link)){
                $entry['Params']['Feed item']['Item link']=['tag'=>'a','href'=>$link,'element-content'=>'Open','title'=>$entry['Name'],'target'=>'_blank','class'=>'btn'];
            }
            $entry=$this->oc['SourcePot\Datapool\Tools\MiscTools']->addEntryId($entry,['Source','Group','Folder','Name'],'0','',FALSE);
            $tmpFile='';
            if (isset($src)){
                // create file name from url
                $urlComps=parse_url($src)?:[];
                parse_str($urlComps['query']??'',$queryArr);
                $fileNameComps=pathinfo($urlComps['path']??'');
                $entry['Params']['Feed item']['Item media query']=$queryArr;
                $fileName=preg_replace('/[^A-Za-z0-9]/','_',$entry['Name']??'Entry Name missing');
                // store media file
                // the extension comes from the feed url and the tmp dir is public: never keep an executable extension
                $tmpExtension=$this->oc['SourcePot\Datapool\Foundation\Filespace']->safePublicExtension($fileNameComps['extension']??'','file');
                // the query is ignored because it might change with each request
                $mediaSource=($urlComps['host']??'').($urlComps['path']??'');
                $entry['Params']['Feed item']['Item media source']=$mediaSource;
                $fileContent=($this->hasMedia($entry,$mediaSource))?'':$this->loadMedia($src);
                if (!empty($fileContent)){
                    $tmpFile=$tmpDir.$fileName.'.'.$tmpExtension;
                    file_put_contents($tmpFile,$fileContent);
                }
            }
            // finalize entry
            if (is_file($tmpFile)){
                $this->oc['SourcePot\Datapool\Foundation\Filespace']->file2entry($tmpFile,$entry,FALSE,TRUE);
            } else {
                $this->oc['SourcePot\Datapool\Foundation\Database']->updateEntry($entry,TRUE);
            }
            $context['itemCount']++;
        }
        if (!empty($context['errors'])){
            $context['errors']=implode(', ',$context['errors']);
            $this->oc['logger']->log('error','Function "{class} &rarr; {function}()" feed processing for "{url}" finished with errors: {errors}.',$context);
            return [];
        }
        if ($context['itemCount']===0){return [];}
        return ['Group'=>$entryTemplate['Group'],'Folder'=>$entryTemplate['Folder'],'Expires'=>$entryTemplate['Expires']];
    }

    /**
    * @return bool TRUE if the media file of the feed item was already stored by an earlier run
    */
    private function hasMedia(array $entry,string $mediaSource):bool
    {
        $selector=['Source'=>$entry['Source'],'EntryId'=>$entry['EntryId']];
        if (!is_file($this->oc['SourcePot\Datapool\Foundation\Filespace']->selector2file($selector))){return FALSE;}
        $existingEntry=$this->oc['SourcePot\Datapool\Foundation\Database']->entryById($selector,TRUE);
        return ($existingEntry['Params']['Feed item']['Item media source']??NULL)===$mediaSource;
    }

    /**
    * Downloads a media file linked by a feed. The url comes from outside and must not be trusted:
    * only http(s) is allowed and the server must have a public IP address, both is checked for each redirect too.
    * @return string The file content or an empty string if the download was refused or failed
    */
    private function loadMedia(string $url):string
    {
        $context=['class'=>__CLASS__,'function'=>__FUNCTION__,'mediaUrl'=>$url,'msg'=>'too many redirects'];
        try {
            // one client for all media files: open connections are reused, they were opened to a checked IP address
            $this->mediaClient??=new \GuzzleHttp\Client(['handler'=>\GuzzleHttp\HandlerStack::create(new \GuzzleHttp\Handler\CurlHandler())]);
            $uri=new \GuzzleHttp\Psr7\Uri($url);
            for($request=0;$request<=self::MEDIA_MAX_REDIRECTS;$request++){
                $ip=$this->getPublicIp($uri);
                if ($ip===''){
                    $context['msg']='"'.$uri.'" is not a public http(s) address';
                    break;
                }
                $port=$uri->getPort()??($uri->getScheme()==='https'?443:80);
                $response=$this->mediaClient->request('GET',$uri,[
                    'connect_timeout'=>10,
                    'timeout'=>self::MEDIA_TIMEOUT,
                    'proxy'=>'',                // a proxy would resolve the host name again
                    'allow_redirects'=>FALSE,   // redirects are followed by this loop
                    'curl'=>[
                        // connect to the checked IP address only, the host name is not resolved again
                        CURLOPT_RESOLVE=>['*:'.$port.':'.$ip],
                        CURLOPT_NOPROGRESS=>FALSE,
                        CURLOPT_XFERINFOFUNCTION=>fn($ch,int $size,int $loaded):int=>intval(max($size,$loaded)>self::MEDIA_MAX_SIZE),
                    ],
                ]);
                if ($response->getStatusCode()<300){
                    return (string)$response->getBody();
                }
                $uri=\GuzzleHttp\Psr7\UriResolver::resolve($uri,new \GuzzleHttp\Psr7\Uri($response->getHeaderLine('Location')));
            }
        } catch (\GuzzleHttp\Exception\GuzzleException|\InvalidArgumentException $e) {
            $context['msg']=$e->getMessage();
        }
        $this->oc['logger']->log('warning','Function "{class} &rarr; {function}()" did not load "{mediaUrl}": {msg}',$context);
        return '';
    }

    /**
    * @return string The IP address of the host or an empty string if the uri is not http(s) or any of its addresses is not public
    */
    private function getPublicIp(\Psr\Http\Message\UriInterface $uri):string
    {
        $host=trim($uri->getHost(),'[]');
        if (!in_array($uri->getScheme(),['http','https'],TRUE) || $host===''){
            return '';
        }
        if (filter_var($host,FILTER_VALIDATE_IP)){
            $ips=[$host];
        } else {
            $ips=gethostbynamel($host)?:array_column(@dns_get_record($host,DNS_AAAA)?:[],'ipv6');
        }
        foreach($ips as $ip){
            if (!filter_var($ip,FILTER_VALIDATE_IP,FILTER_FLAG_NO_PRIV_RANGE|FILTER_FLAG_NO_RES_RANGE|FILTER_FLAG_GLOBAL_RANGE)){
                return '';
            }
            // public IPv6 addresses start with 2 or 3, others might contain an internal IPv4 address
            if (str_contains($ip,':') && !in_array(bin2hex(inet_pton($ip))[0],['2','3'],TRUE)){
                return '';
            }
        }
        $ip=$ips[0]??'';
        return str_contains($ip,':')?'['.$ip.']':$ip;
    }

    /**
    * Maps the values of a feed or feed item to the keys provided by the mapping. If multiple values match the same key:
    * an exact field name is preferred over a field name containing the mapping key and the item's own field over a nested field.
    */
    private function mapArray(array $in, $mapping):array
    {
        $mapping=(is_array($mapping))?$mapping:[(string)$mapping];
        $flatIn=$this->oc['SourcePot\Datapool\Tools\MiscTools']->arr2flat($in);
        $out=$ranks=[];
        foreach($flatIn as $flatKey=>$value){
            if (empty($value)){continue;}
            $value=(string)$value;
            $keyComps=explode(\SourcePot\Datapool\Root::ONEDIMSEPARATOR,strval($flatKey));
            $key=array_pop($keyComps);
            // an image within the text is used as media file, the text itself is kept
            if (isset($mapping['url']) && preg_match('/\ssrc="([^"]+)"/',$value,$match)){
                $out[$mapping['url']]=$this->oc['SourcePot\Datapool\Tools\MiscTools']->stripTags($match[1]);
                $ranks[$mapping['url']]=0;
            }
            $toKey=$mapping[$key]??NULL;
            $rank=0;
            if ($toKey===NULL){
                // fallback: the key contains a mapping key, e.g. "media:title", this must not replace an exact match, e.g. "width" contains "id"
                foreach($mapping as $fromKey=>$mappedKey){
                    if (strpos($key,strval($fromKey))===FALSE){continue;}
                    $toKey=$mappedKey;
                    break;
                }
                if ($toKey===NULL){continue;}
                $rank=1000;
            }
            // media urls are nested by design, e.g. "media:thumbnail" -> "url": the last one is used
            if ($toKey!=='src'){$rank+=count($keyComps);}
            if ($rank>($ranks[$toKey]??PHP_INT_MAX)){continue;}
            $value=$this->oc['SourcePot\Datapool\Tools\MiscTools']->stripTags($value);
            if (trim($value)===''){continue;}   // e.g. a description containing an image only
            $out[$toKey]=$value;
            $ranks[$toKey]=$rank;
        }
        return $out;
    }

    private function getFeedDate(string $dateTimeString):array
    {
        $dateTimeArr=['string'=>$dateTimeString];
        try{
            $dateTime=new \DateTime($dateTimeString);
        } catch(\Exception $e){
            // an invalid date must not stop the processing of the feed
            $dateTime=new \DateTime('now');
        }
        $dateTime->setTimeZone(new \DateTimeZone(\SourcePot\Datapool\Root::DB_TIMEZONE));
        $dateTimeArr['DB_TIMEZONE']=$dateTime->format('Y-m-d H:i:s');
        return $dateTimeArr;
    }

    /******************************************************************************************************************************************
    * DATASOURCE: Feed receiver
    *
    * 'EntryId' ... arr-property selects the inbox
    * 
    */
    
    public function receive(string $id):array
    {
        $context=['class'=>__CLASS__,'function'=>__FUNCTION__,'Feed items loaded'=>0,'Already processed an skipped'=>0];
        // receive new items from current feed
        $arr=$this->oc['SourcePot\Datapool\Foundation\Job']->trigger(['run'=>__CLASS__]);
        // copy feed items to canvas element
        $canvasElement=$this->id2canvasElement($id);
        $targetSelector=$canvasElement['Content']['Selector'];
        $processId=$this->oc['SourcePot\Datapool\Tools\MiscTools']->getHash($targetSelector);
        $targetSelector=$this->oc['SourcePot\Datapool\Tools\MiscTools']->arrRemoveEmpty($targetSelector);
        foreach($this->oc['SourcePot\Datapool\Foundation\Database']->entryIterator(['Source'=>$this->entryTable],TRUE,'Read','Date') as $feedItem){
            if ($this->oc['SourcePot\Datapool\Tools\MiscTools']->wasTouchedByClass($feedItem,$processId,FALSE,TRUE)){
                // feed entry was already processed
                $context['Already processed an skipped']++;                    
            } else {
                $entry=$this->oc['SourcePot\Datapool\Foundation\Database']->moveEntryOverwriteTarget($feedItem,$targetSelector,TRUE,FALSE,TRUE,TRUE);
                $context['Feed items loaded']++;
            }
        }
        return ['Feed URL processed'=>$arr['jobVars']['Feed URL processed'],'Feed items loaded'=>$context['Feed items loaded'],'Already processed an skipped'=>$context['Already processed an skipped']];
    }
    
    public function receiverPluginHtml(array $arr):string
    {
        $html='';
        return $html;
    }

    public function receiverSelector(string $id):array
    {
        return ['Source'=>$this->entryTable];
    }    

    private function id2canvasElement($id):array
    {
        $canvasElement=['Source'=>$this->oc['SourcePot\Datapool\Foundation\DataExplorer']->getEntryTable(),'EntryId'=>$id];
        return $this->oc['SourcePot\Datapool\Foundation\Database']->entryById($canvasElement,TRUE);
    }

    /******************************************************************************************************************************************
    * HomeApp Interface Implementation
    * 
    */
    
    public function getHomeAppWidget(string $name):array
    {
        $selector=['Source'=>$this->entryTable,'refreshInterval'=>10];
        $element=['element-content'=>'','style'=>[]];
        $element['element-content'].=$this->oc['SourcePot\Datapool\Tools\HTMLbuilder']->element(['tag'=>'h1','element-content'=>'News','keep-element-content'=>TRUE]);
        $element['element-content'].=$this->oc['SourcePot\Datapool\Foundation\Container']->container('News item '.__FUNCTION__,'generic',$selector,['method'=>'userItemHtml','classWithNamespace'=>__CLASS__],['style'=>['border'=>'none']]);
        return $element;
    }
    
    public function getHomeAppInfo():string
    {
        $info='This widget presents the news.';
        return $info;
    }

    private function updateUserSpecificItems()
    {
        $_SESSION[__CLASS__]['userItems']=[];
        $user=$this->oc['SourcePot\Datapool\Root']->getCurrentUser();
        $selector=['Source'=>$this->entryTable];
        $selectors=[];
        $town=trim($user['Content']['Address']['Town']??'');
        if ($town!==''){$selectors[]=$selector+['Name'=>'%'.$town.'%'];}
        $tags=preg_split('/[,;|\f\t\n\v\r]+/',$user['Content']['Misc']['My tags']??'');
        foreach($tags as $tag){
            $tag=trim($tag);
            if (mb_strlen($tag)<3){continue;}
            $selectors[]=$selector+['Content'=>'%'.$tag.'%'];
        }
        // neither town nor tags -> latest news
        if (empty($selectors)){$selectors[]=$selector;}
        foreach($selectors as $id=>$selector){
            foreach($this->oc['SourcePot\Datapool\Foundation\Database']->entryIterator($selector,FALSE,'Read','Date',FALSE,10,0) as $entry){
                $_SESSION[__CLASS__]['userItems'][$entry['EntryId']]=['Source'=>$this->getEntryTable(),'EntryId'=>$entry['EntryId'],'SelectorId'=>$id];
            }
        }
    }

    private function getUserSpecificItem():array
    {
        // try to get feed item
        if (empty($_SESSION[__CLASS__]['userItems'])){
            $this->updateUserSpecificItems();
        }
        $feedItemEntrySelector=array_pop($_SESSION[__CLASS__]['userItems']);
        $feedItem=$this->oc['SourcePot\Datapool\Foundation\Database']->entryById($feedItemEntrySelector??[]);
        if (empty($feedItem)){
            // final try to get feed item
            $this->updateUserSpecificItems();    
            $feedItemEntrySelector=array_pop($_SESSION[__CLASS__]['userItems']);
            $feedItem=$this->oc['SourcePot\Datapool\Foundation\Database']->entryById($feedItemEntrySelector??[]);
        }
        return $feedItem;
    }

    public function userItemHtml(array $arr):array
    {
        $presentArr=['callingClass'=>__CLASS__,'callingFunction'=>__FUNCTION__,'selector'=>$this->getUserSpecificItem()];
        $arr['html']=$this->oc['SourcePot\Datapool\Tools\HTMLbuilder']->presentEntry($presentArr);
        return $arr;
    }
    
    /******************************************************************************************************************************************
    * Haystack interface
    */

    public function query(string $query, int $limit=10, array $tags=[], string $language=''):array
    {
        $selector=['Source'=>$this->entryTable,'Content'=>'%'.$query.'%'];
        if (!empty($language)){
            $selector['Group']=strtoupper($language).' - %';
        }
        $index=0;
        $entries=[];
        foreach($this->oc['SourcePot\Datapool\Foundation\Database']->entryIterator($selector,FALSE,'Read','Date',FALSE,$limit) as $entry){
            $entries[$index]=$entry;
            $entries[$index]['sample']=$this->oc['SourcePot\Datapool\Foundation\Haystack']->getQuerySampleText($entry,'Content',$query);
            $index++;
        }
        return $entries;
    }

}
?>
