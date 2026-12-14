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

class GeoTools{

    private $oc=[];

    private const INIT_MAP_LOCATION='48.1520963,11.5111696,4';   // lat,lon,zoom
    private const MAX_LOCATION_AGE=120;
    private const NOMINATIM_TIMEOUT=8;   // seconds per OpenStreetMap (Nominatim) request, address search and reverse lookup
    private const MISSING_PERMISSION_ELEMENT=[
        'tag'=>'p',
        'element-content'=>'OpenStreetMap permission missing! Adjust data protection / cookie settings on the start page (Home) to enable OpenStreetMap on this page.',
        'keep-element-content'=>TRUE,
        'style'=>['color'=>'#c00','padding'=>'0.5rem'],
    ];

    private $referrer='';
    private $permitted=[];
    private $alias=[
        'Number'=>'House number','Street number'=>'House number','House_number'=>'House number','House number'=>'House number',
        'Road'=>'Street','Street'=>'Street',
        'City'=>'Town','Village'=>'Town','Stadt'=>'Town','Town'=>'Town',
        'Postcode'=>'Zip','Post code'=>'Zip','Post_code'=>'Zip','Zip'=>'Zip',
        'Bundesland'=>'State','State'=>'State',
        'Country'=>'Country',
        'Country_code'=>'Country code','Country code'=>'Country code',
    ];
    
    private $countryCodes=[];
    
    public function __construct(array $oc)
    {
        $this->oc=$oc;
    }

    Public function loadOc(array $oc):void
    {
        $this->oc=$oc;
    }

    public function init()
    {
        $this->permitted=[
            'OpenStreetMap'=>$this->oc['SourcePot\Datapool\Cookies\Cookies']->permitted('OpenStreetMap'),
            'Your location data'=>$this->oc['SourcePot\Datapool\Cookies\Cookies']->permitted('Your location data'),
        ];
        // get HTTP Referrer
        $this->referrer=$_SERVER['HTTP_HOST'].$_SERVER['REQUEST_URI'];
        $queryPos=mb_strpos($this->referrer,'?');
        if ($queryPos!==FALSE){$this->referrer=mb_substr($this->referrer,0,$queryPos);}
        // load country codes
        $file=$GLOBALS['dirs']['setup'].'/countryCodes.json';
        if (!is_file($file)){
            $this->oc['logger']->log('error','File "countryCodes.json" missing.',[]);    
        }
        $cc=file_get_contents($file);
        $this->countryCodes=$this->oc['SourcePot\Datapool\Tools\MiscTools']->json2arr($cc);
        if (empty($this->countryCodes)){
            $this->oc['logger']->log('error','File error "countryCodes.json"',[]);    
        }
    }

    public function updateUserLocationHook(array $arr=[]):array
    {
        $context=['class'=>__CLASS__,'function'=>__FUNCTION__];
        $context+=$arr['Geo']??[];
        $arr['html']=$arr['html']??'';
        if (isset($arr['Geo']['lat'])){
            // get user
            $userId=$this->oc['SourcePot\Datapool\Cookies\Cookies']->getSettingsCookieValue('UserId')??$this->oc['SourcePot\Datapool\Root']->getCurrentUserEntryId();;
            $userName=$this->oc['SourcePot\Datapool\Foundation\User']->userAbstract($userId,1);
            $signalName='Geo '.$userId;
            // get signal properties, skip location if last location is younger than threshold
            $properties=$this->oc['SourcePot\Datapool\Foundation\Signals']->getSignalProperties(__CLASS__,__FUNCTION__,$signalName);
            if ($properties['lastValueAge']<self::MAX_LOCATION_AGE){
                return $arr;
            }
            // get current location & address
            $arr['Geo']['accuracy [m]']=round(floatval($arr['Geo']['accuracy']),2);
            unset($arr['Geo']['accuracy']);
            $addressArr=$this->location2address(['Params'=>['Geo'=>['lat'=>$arr['Geo']['lat'],'lon'=>$arr['Geo']['lon'],'alt'=>$arr['Geo']['alt']]],'targetKey'=>'Address']);
            $arr['Geo']['address']=$addressArr['Params']['Address']['display_name']??'';
            $this->oc['SourcePot\Datapool\Foundation\Signals']->updateSignal(__CLASS__,__FUNCTION__,$signalName,$arr['Geo'],'geo',['label'=>$userName,'description'=>'Location data of user '.$userName]);
        } else if (isset($arr['Geo']['error']) && isset($arr['Geo']['message'])){
            $this->oc['logger']->log('notice','{class}→{function}(): User location error "{error}" with message "{message}"',$context);
        } else if ($this->permitted['Your location data']){
            $arr['html'].=$this->oc['SourcePot\Datapool\Foundation\Element']->element(['tag'=>'p','id'=>'user-location-hook','element-content'=>'User location hook','style'=>['display'=>'none']]);
        }
        return $arr;   
    }

    public function location2address(array $entry,$targetKey='Address',bool $isDebugging=FALSE):array
    {
        $debugArr=['entry_in'=>$entry];
        $entry['Params'][$targetKey]=[];
        if ($this->permitted['OpenStreetMap'] && isset($entry['Params']['Geo']['lon']) && isset($entry['Params']['Geo']['lat'])){
            $this->oc['logger']->log('info','Method "{method}" called for entry with location lat={lat}, lon={lon}',['method'=>__FUNCTION__]+$entry['Params']['Geo']);
            $entry['Params']['Geo']['lat']=floatval($entry['Params']['Geo']['lat']);
            $entry['Params']['Geo']['lon']=floatval($entry['Params']['Geo']['lon']);
            $options=[
                'headers'=>['Accept'=>'application/xml','Content-Type'=>'text/plain'],
                'query'=>$entry['Params']['Geo']
            ];
            $client = new \GuzzleHttp\Client(['headers'=>['Referer'=>$this->referrer],'base_uri'=>'https://nominatim.openstreetmap.org','connect_timeout'=>self::NOMINATIM_TIMEOUT,'timeout'=>self::NOMINATIM_TIMEOUT]);
            try{
                $response=$client->request('GET','/reverse',$options);
                $response=$this->oc['SourcePot\Datapool\Tools\MiscTools']->xml2arr($response->getBody()->getContents());
            } catch (\Exception $e){
                $response=['method'=>__FUNCTION__,'exception'=>$e->getMessage()];
                $this->oc['logger']->log('notice','Method "{method}" failed with {exception}',$response);
            }
            $debugArr['response']=$response;
            if (isset($response['addressparts'])){
                $entry['Params'][$targetKey]=$this->normalizeAddress($response['addressparts']);
                if (isset($entry['Content'][$targetKey])){$entry['Content'][$targetKey]=$entry['Params'][$targetKey];}
                if (isset($response['result'])){
                    $entry['Content']['Location/Destination']['display_name']=$entry['Params'][$targetKey]['display_name']=$response['result'];
                } else {
                    $entry['Content']['Location/Destination']['display_name']=$entry['Params'][$targetKey]['display_name']=implode(', ',$response['addressparts']);
                }
            }
            $debugArr['entry_out']=$entry;
        }
        if ($isDebugging){
            $this->oc['SourcePot\Datapool\Tools\MiscTools']->arr2file($debugArr);
        }
        return $entry;
    }
    
    /**
    * Looks up the position (Params|Geo) of the entry's address (Content|Address or Content|Location/Destination) on OpenStreetMap.
    * - The lookup only runs when the address has changed since the last lookup (OpenStreetMap usage policy).
    * - If the structured search finds nothing, a free-text search including country and company is tried.
    * - If the address is not found or removed, a position from an earlier address lookup is removed and Params|Location lookup records the result.
    *   Positions from other sources, e.g. photo GPS data, are never removed.
    * - If OpenStreetMap can't be reached, the entry is not changed and the lookup is repeated with the next save.
    */
    public function address2location(array $entry,bool $isDebugging=FALSE):array
    {
        $debugArr=['entry_in'=>$entry];
        if (!empty($entry['Content']['Address']) && is_array($entry['Content']['Address'])){
            $address=$entry['Content']['Address'];
        } else if (isset($entry['Content']['Location/Destination']) && is_array($entry['Content']['Location/Destination'])){
            $address=$entry['Content']['Location/Destination'];
        } else {
            return $entry;
        }
        if (!$this->permitted['OpenStreetMap']){
            return $entry;
        }
        $lookupKey=$this->addressLookupKey($address);
        $lastLookup=(is_array($entry['Params']['Location lookup']??NULL))?$entry['Params']['Location lookup']:[];
        if (isset($lastLookup['Query'])){
            $lastKey=$lastLookup['Query'];
        } else if (is_array($entry['Params']['Address']??NULL)){
            // entries looked up before "Location lookup" was introduced
            $lastKey=$this->addressLookupKey($entry['Params']['Address']);
        } else {
            $lastKey=NULL;
        }
        $hasPosition=!empty($entry['Params']['Geo']['lat']);
        if ($lookupKey===$lastKey && ($hasPosition || ($lastLookup['Status']??'')==='not found')){
            // address unchanged
            return $entry;
        }
        if ($lookupKey===''){
            // address removed
            if (empty($lastKey)){return $entry;}
            if ($this->isLookedUpPosition($entry)){
                $entry['Params']['Geo']=$entry['Params']['Address']=NULL;
            }
            $entry['Params']['Location lookup']=NULL;
            return $entry;
        }
        // structured search and free-text search (incl. country and company)
        // without street but with company, the free-text search goes first: the structured search would only find the town
        $searches=[];
        $query=$this->getRequestAddress($address);
        if (!empty($query)){$searches['structured']=$query;}
        $freeTextSearch=['free text'=>['q'=>$this->getFreeTextAddress($address),'format'=>'json']];
        if (trim(strval($address['Street']??''))==='' && trim(strval($address['Company']??''))!==''){
            $searches=$freeTextSearch+$searches;
        } else {
            $searches=$searches+$freeTextSearch;
        }
        $debugArr['searches']=$searches;
        $result=[];
        $isFirstSearch=TRUE;
        foreach($searches as $search){
            if (!$isFirstSearch){
                // OpenStreetMap usage policy: max. 1 request per second
                usleep(1000000);
            }
            $isFirstSearch=FALSE;
            $result=$this->nominatimSearch($search);
            if ($result!==[]){break;}
        }
        $debugArr['response']=$result;
        if ($result===FALSE){
            // OpenStreetMap not reachable (logged by nominatimSearch), keep the entry as it is and try again with the next save
        } else if (empty($result)){
            if ($this->isLookedUpPosition($entry)){
                $entry['Params']['Geo']=$entry['Params']['Address']=NULL;
            }
            $entry['Params']['Location lookup']=['Query'=>$lookupKey,'Status'=>'not found','Timestamp'=>time()];
            $this->oc['logger']->log('notice','Address "{address}" not found on OpenStreetMap, please check the spelling.',['address'=>$this->getFreeTextAddress($address)]);
        } else {
            $entry['Params']['Geo']=$result;
            $entry['Params']['Address']=$address;
            $entry['Params']['Location lookup']=['Query'=>$lookupKey,'Status'=>'found','Timestamp'=>time()];
        }
        $debugArr['entry_out']=$entry;
        if ($isDebugging){
            $this->oc['SourcePot\Datapool\Tools\MiscTools']->arr2file($debugArr);
        }
        return $entry;
    }

    /**
    * @return array|bool The first search result, [] if nothing was found or FALSE if the request failed.
    */
    private function nominatimSearch(array $query):array|bool
    {
        try{
            $client=new \GuzzleHttp\Client(['headers'=>['Referer'=>$this->referrer],'base_uri'=>'https://nominatim.openstreetmap.org','connect_timeout'=>self::NOMINATIM_TIMEOUT,'timeout'=>self::NOMINATIM_TIMEOUT]);
            $response=$client->request('GET','/search',['headers'=>[],'query'=>$query]);
            $response=$this->oc['SourcePot\Datapool\Tools\MiscTools']->json2arr($response->getBody()->getContents());
        } catch (\Exception $e){
            $this->oc['logger']->log('notice','Method "{method}" failed with {exception}',['method'=>__FUNCTION__,'exception'=>$e->getMessage()]);
            return FALSE;
        }
        return (is_array($response) && isset($response[0]) && is_array($response[0]))?$response[0]:[];
    }

    /**
    * @return string The address fields relevant for the lookup, used to detect address changes. Empty if the address is empty.
    */
    private function addressLookupKey(array $address):string
    {
        $parts=[];
        foreach(['Company','Street','House number','Zip','Town','State','Country'] as $key){
            $parts[]=trim(strval($address[$key]??''));
        }
        return (implode('',$parts)==='')?'':implode('|',$parts);
    }

    private function getFreeTextAddress(array $address):string
    {
        $value=fn($key)=>trim(strval($address[$key]??''));
        $parts=[];
        if ($value('Street')===''){
            // without street the company might be the only hint, e.g. "Deutsches Museum"
            $parts[]=$value('Company');
        }
        $parts[]=trim($value('Street').' '.$value('House number'));
        $parts[]=trim($value('Zip').' '.$value('Town'));
        $parts[]=$value('State');
        $parts[]=$value('Country');
        return implode(', ',array_filter($parts,fn($part)=>$part!==''));
    }

    private function isLookedUpPosition(array $entry):bool
    {
        return isset($entry['Params']['Geo']['place_id']) || isset($entry['Params']['Geo']['osm_id']);
    }
    
    public function normalizeAddress(array $address):array
    {
        $normAddress=[];
        foreach ($address as $oldKey=>$value){
            $newKey=ucfirst($oldKey);
            if (isset($this->alias[$newKey])){
                $newKey=$this->alias[$newKey];
                $normAddress[$newKey]=$value;
            }
        }
        return $normAddress;
    }

    private function getRequestAddress(array $address=[]):array
    {
        $osmAlias=[
            'House number'=>'housenumber',
            'Street'=>'street',
            'Town'=>'city',
            'State'=>'state',
            //'Country'=>'country',
            'Zip'=>'postalcode'
            ];
        $query=[];
        foreach($osmAlias as $from=>$to){
            if (empty($address[$from])){continue;}
            if (isset($address[$from])){$query[$to]=trim($address[$from]);}
        }
        if (!empty($query['housenumber']) && isset($query['street'])){
            $query['street']=$query['housenumber'].' '.$query['street'];
            unset($query['housenumber']);
        }
        if (!empty($query)){$query['format']='json';}
        return $query;
    }

    public function getMapHtml(array $arr):array
    {
        // This method returns the html-code for a map.
        // The map is based on the data provided by $entry['Params']['Geo'], if $entry is empty the current user obj will be used
        //
        $template=['style'=>['float'=>'left','clear'=>'both','min-width'=>'31rem','min-height'=>'19rem',],'class'=>'ep-std','dL'=>0.001];
        $arr=array_replace_recursive($template,$arr);
        $arr['html']=$arr['html']??'';
        if (!$this->permitted['OpenStreetMap']){
            $arr['html'].=$this->oc['SourcePot\Datapool\Foundation\Element']->element(self::MISSING_PERMISSION_ELEMENT);
            return $arr;
        }
        if (empty($arr['selector'])){
            return $arr;
        }
        $entry=$arr['selector'];
        if (empty($entry['Params']['Geo']['lat'])){
            if (($entry['Params']['Location lookup']['Status']??'')==='not found'){
                $arr['html'].=$this->oc['SourcePot\Datapool\Foundation\Element']->element(['tag'=>'p','element-content'=>'Address not found on OpenStreetMap, please check the spelling.','keep-element-content'=>TRUE,'style'=>['color'=>'#c00','padding'=>'0.5rem']]);
            }
            return $arr;
        }
        $entry['Params']['Geo']['lat']=floatval($entry['Params']['Geo']['lat']);
        $entry['Params']['Geo']['lon']=floatval($entry['Params']['Geo']['lon']);
        $bbLat1=$entry['Params']['Geo']['lat']-$arr['dL'];
        $bbLat2=$entry['Params']['Geo']['lat']+$arr['dL'];
        $bbLon1=$entry['Params']['Geo']['lon']-$arr['dL'];
        $bbLon2=$entry['Params']['Geo']['lon']+$arr['dL'];
        $elementArr=['tag'=>'iframe','element-content'=>'','style'=>$arr['style'],'class'=>$arr['class']];
        $elementArr['src']='https://www.openstreetmap.org/export/embed.html?bbox='.$bbLon1.','.$bbLat1.','.$bbLon2.','.$bbLat2.'&marker='.$entry['Params']['Geo']['lat'].','.$entry['Params']['Geo']['lon'].'&layer=mapnik';
        $arr['html'].=$this->oc['SourcePot\Datapool\Foundation\Element']->element($elementArr);
        $arr['html'].=$this->getMapLink($entry);
        return $arr;
    }
    
    private function getMapLink(array $entry):string
    {
        if (!$this->permitted['OpenStreetMap'] || empty($entry['Params']['Geo'])){
            return '';
        }
        $href='http://www.openstreetmap.org/';
        $href.='?lat='.$entry['Params']['Geo']['lat'].'&amp;lon='.$entry['Params']['Geo']['lon'];
        $href.='&amp;zoom=16&amp;layers=M&amp;mlat='.$entry['Params']['Geo']['lat'].'&amp;mlon='.$entry['Params']['Geo']['lon'];
        $html=$this->oc['SourcePot\Datapool\Foundation\Element']->element(['tag'=>'a','class'=>'btn','href'=>$href,'element-content'=>'Open Map','target'=>'_blank','style'=>['clear'=>'left']]);
        $href='https://www.google.de/maps/@'.$entry['Params']['Geo']['lat'].','.$entry['Params']['Geo']['lon'].',16z';
        $html.=$this->oc['SourcePot\Datapool\Foundation\Element']->element(['tag'=>'a','class'=>'btn','href'=>$href,'element-content'=>'Open Google Maps','target'=>'_blank']);
        $html=$this->oc['SourcePot\Datapool\Foundation\Element']->element(['tag'=>'div','element-content'=>$html,'keep-element-content'=>TRUE,'style'=>['margin'=>'5px 5px 10px 2px']]);
        return $html;
    }
    
    public function getCountryCodes(string|bool $country=FALSE):array
    {
        if ($country===FALSE){
            return $this->countryCodes;
        } else {
            foreach($this->countryCodes as $code=>$ccArr){
                if (stripos($ccArr['Country'],$country)===FALSE){continue;}
                return $ccArr;
                break;
            }
            return [];
        }
    }
    
    public function getDynamicMap(array $arr=[]):string
    {
        $html='';
        if ($this->permitted['OpenStreetMap']){
            $html='';
        } else {
            return $this->oc['SourcePot\Datapool\Foundation\Element']->element(self::MISSING_PERMISSION_ELEMENT);
        }
        $arr['tag']='div';
        $arr['id']='dynamic-map';
        $arr['style']['width']=600;
        $arr['style']['height']=400;
        $arr['function']=__FUNCTION__;
        $arr['data-location']=$arr['data-location']??self::INIT_MAP_LOCATION;
        $arr['element-content']=$arr['element-content']??' ';
        $arr['keep-element-content']=$arr['keep-element-content']??TRUE;
        $html.=$this->oc['SourcePot\Datapool\Foundation\Element']->element($arr);
        $matrix=[['value'=>$html]];
        $html=$this->oc['SourcePot\Datapool\Tools\HTMLbuilder']->table(['matrix'=>$matrix,'hideHeader'=>TRUE,'hideKeys'=>TRUE,'keep-element-content'=>TRUE,'style'=>['clear'=>'both'],'caption'=>'Map']);
        return $html;
    }
    
}
?>