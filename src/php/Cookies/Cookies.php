<?php
/*
* This file is part of the Datapool CMS package.
* @package Datapool
* @author Carsten Wallenhauer <admin@datapool.info>
* @copyright 2023 to today Carsten Wallenhauer
* @license https://www.gnu.org/licenses/agpl-3.0.html AGPL-v3
*/
declare(strict_types=1);

namespace SourcePot\Datapool\Cookies;

class Cookies implements \SourcePot\Datapool\Interfaces\App{
    
    private const APP_ACCESS='ALL_R';
    
    private $oc;
    
    const COOKIE_LIFETIME=2592000;

    const PERMISSIONS_COOKIE=[
        'Essential cookies'=>['disabled'=>TRUE,'initialSetting'=>TRUE,'description'=>'The "session cookie" and the "dataprotection cookie" are essential for the correct functioning of this web page. The "session cookie" stores your login status based on a session id. The "dataprotection cookie" stores your settings.'],
        'OpenStreetMap'=>['disabled'=>FALSE,'initialSetting'=>TRUE,'description'=>'If you permit this, this web page may send location or address data embedded in files or entered by you to OpenStreetMap for processing, e.g. to display a location on a map or to specify an address in relation to a location.'],
        'Your location data'=>['disabled'=>FALSE,'initialSetting'=>FALSE,'description'=>'If you give permission, the website will process and store the location information provided by your web browser.'],
    ];

    private $permissionsCookie=[];
    private $settingsCookie=[];
  
    private $entryTable='';
    private $entryTemplate=[
        'Read'=>['type'=>'SMALLINT UNSIGNED','value'=>'ALL_MEMBER_R','Description'=>'This is the entry specific Read access setting. It is a bit-array.'],
        'Write'=>['type'=>'SMALLINT UNSIGNED','value'=>'ALL_CONTENTADMIN_R','Description'=>'This is the entry specific Write access setting. It is a bit-array.'],
    ];

    public function __construct($oc)
    {
        $this->oc=$oc;
        $table=str_replace(__NAMESPACE__,'',__CLASS__);
        $this->entryTable=mb_strtolower(trim($table,'\\'));
        $this->permissionsCookie=$this->refreshPermissionsCookie();
        $this->settingsCookie=$this->refreshSettingsCookie();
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

    
    public function run(array|bool $arr=TRUE):array
    {
        if ($arr===TRUE){
            return ['Category'=>'Cookies','Emoji'=>'&#9737;','Label'=>'Cookies','Read'=>self::APP_ACCESS,'Class'=>__CLASS__];
        } else {
            $arr['toReplace']['{{content}}']=$this->oc['SourcePot\Datapool\Foundation\Container']->container('Cookies form','generic',['Source'=>$this->getEntryTable()],['method'=>'permissionsCookieForm','classWithNamespace'=>__CLASS__,],['style'=>['border'=>'none']]);
            $arr['toReplace']['{{content}}'].=$this->oc['SourcePot\Datapool\Foundation\Container']->container('Settings form','generic',['Source'=>$this->getEntryTable()],['method'=>'settingsCookieForm','classWithNamespace'=>__CLASS__,],['style'=>['border'=>'none']]);
            return $arr;
        }
    }

    /*  DATAPROTECTION COOKIE - PERMISSIONS
     * 
     */

    public function permitted(string $key):bool|array
    {
        if (empty($key)){
            return $this->permissionsCookie;
        }
        return $this->permissionsCookie[$key]??FALSE;
    }

    private function cookieOptions():array
    {
        return [
            'expires'=>time()+self::COOKIE_LIFETIME,
            'path'=>'/',
            'domain'=>'',
            'secure'=>isset($_SERVER['HTTPS']) && $_SERVER['HTTPS']==='on',
            'httponly'=>TRUE,
            'samesite'=>'Strict', // None || Lax  || Strict
        ];
    }

    /**
    * Returns the decoded cookie, or an empty array if the cookie is missing or damaged
    */
    private function decodeCookie(string $name):array
    {
        $values=json_decode(strval($_COOKIE[$name]??''),TRUE);
        return (is_array($values))?$values:[];
    }

    /**
    * Returns valid permissions: known names with boolean values only, disabled permissions always keep their initial setting
    */
    private function validPermissions(array $values):array
    {
        $permissions=[];
        foreach(self::PERMISSIONS_COOKIE as $name=>$definition){
            $value=$values[$name]??NULL;
            $permissions[$name]=($definition['disabled'] || !is_bool($value))?$definition['initialSetting']:$value;
        }
        return $permissions;
    }

    private function refreshPermissionsCookie():array
    {
        return $this->setPermissionsCookie($this->decodeCookie('dataprotection'));
    }

    private function setPermissionsCookie(array $values):array
    {
        $values=$this->validPermissions($values);
        if (setcookie('dataprotection',json_encode($values),$this->cookieOptions())){
            return $values;
        } else {
            return [];
        }
    }

    public function permissionsCookieForm(array $arr):array
    {
        $context=['class'=>__CLASS__,'function'=>__FUNCTION__];
        // process form
        $formData=$this->oc['SourcePot\Datapool\Foundation\Element']->formProcessing(__CLASS__,__FUNCTION__);
        $name=strval(key($formData['cmd']));
        if (isset(self::PERMISSIONS_COOKIE[$name]) && empty(self::PERMISSIONS_COOKIE[$name]['disabled'])){
            $values=$this->permissionsCookie;
            $values[$name]=boolval(key($formData['cmd'][$name]));
            if (headers_sent()){
                $this->oc['logger']->log('notice','{class}&rarr;{function}() failed to set cookie. Header was sent already',$context);
            } else {
                $values=$this->setPermissionsCookie($values);
                if (empty($values)){
                    $this->oc['logger']->log('notice','{class}&rarr;{function}() permissions cookie update failed.',$context);
                } else {
                    // the new permissions apply to the rest of this request too
                    $this->permissionsCookie=$values;
                    $this->oc['logger']->log('info','{class}&rarr;{function}() permissions cookie updated.',$context);
                }
            }
        }
        // compile html
        $matrix=[];
        foreach(self::PERMISSIONS_COOKIE as $name=>$definition){
            $value=boolval($this->permissionsCookie[$name]??$definition['initialSetting']);
            $btn=['tag'=>'input','type'=>'submit','key'=>[$name,($value?0:1)],'value'=>($value?'TRUE':'FALSE'),'style'=>['line-height'=>'2rem'],'class'=>($value?'status-on':'status-off'),'excontainer'=>TRUE,'callingClass'=>__CLASS__,'callingFunction'=>__FUNCTION__,'disabled'=>$definition['disabled']];
            $description=$this->oc['SourcePot\Datapool\Foundation\Element']->element(['tag'=>'p','element-content'=>$name,'style'=>['clear'=>'both','font-weight'=>'bold','padding-top'=>'1rem']]);
            $description.=$this->oc['SourcePot\Datapool\Foundation\Element']->element(['tag'=>'p','element-content'=>$definition['description'],'keep-element-content'=>TRUE,'style'=>['padding-bottom'=>'1rem']]);
            $matrix[$name]=['Permitted'=>$btn,'Description'=>$description];
        }
        $arr['html']=$this->oc['SourcePot\Datapool\Foundation\Element']->element(['tag'=>'h1','element-content'=>'Cookies and permissions','id'=>'cookies','keep-element-content'=>TRUE]);
        $arr['html'].=$this->oc['SourcePot\Datapool\Tools\HTMLbuilder']->table(['matrix'=>$matrix,'keep-element-content'=>TRUE,'hideKeys'=>TRUE,'hideHeader'=>FALSE,'style'=>['border'=>'none']]);
        return $arr;
    }

    /*  SETTINGS COOKIE
     * 
     */

    private function setSettingsCookieValue(array $settings):bool
    {
        return setcookie('settings',json_encode($settings),$this->cookieOptions());
    }

    private function refreshSettingsCookie():array
    {
        $settings=$this->decodeCookie('settings');
        $this->setSettingsCookieValue($settings);
        return $settings;
    }

    public function setSettingsCookie(string $key,$value):array
    {
        // start from the current settings, so several changes within one request are all kept
        $this->settingsCookie[$key]=$value;
        $this->setSettingsCookieValue($this->settingsCookie);
        return $this->settingsCookie;
    }

    public function getSettingsCookieValue(string|bool $key)
    {
        if ($key===FALSE){
            return $this->settingsCookie;
        } else {
            return $this->settingsCookie[$key]??NULL;
        }
    }

    public function settingsCookieForm(array $arr):array
    {
        // compile html, the cookie content comes from the browser and is escaped
        $matrix=[];
        foreach($this->getSettingsCookieValue(FALSE) as $name=>$value){
            $value=(is_array($value))?json_encode($value):strval($value);
            $matrix['<b>'.htmlspecialchars(strval($name),ENT_QUOTES,'UTF-8').'</b>']=['Value'=>htmlspecialchars($value,ENT_QUOTES,'UTF-8')];
        }
        $arr['html']=$this->oc['SourcePot\Datapool\Foundation\Element']->element(['tag'=>'h1','element-content'=>'Your settings-cookie','id'=>'settings-cookies','keep-element-content'=>TRUE]);
        $arr['html'].=$this->oc['SourcePot\Datapool\Tools\HTMLbuilder']->table(['matrix'=>$matrix,'keep-element-content'=>TRUE,'hideKeys'=>FALSE,'hideHeader'=>FALSE,'style'=>['border'=>'none']]);
        return $arr;
    }

}
?>