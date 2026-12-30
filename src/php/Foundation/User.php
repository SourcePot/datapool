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

class User implements \SourcePot\Datapool\Interfaces\HomeApp{
    
    public const TARGET_USER_GROUP='User_1';

    private $oc=[];
    
    private $entryTable='';
    private $entryTemplate=[
        'Privileges'=>['type'=>'SMALLINT UNSIGNED','value'=>1,'Description'=>'Is the user level the user was granted.'],
        'LoginId'=>['type'=>'VARCHAR(512)','value'=>'','Description'=>'Is a login id derived from the passphrase.']
    ];
    
    private const DEFINITION=[
        'Content'=>[
            'Contact details'=>[
                'Title'=>['@tag'=>'input','@type'=>'text','@default'=>'','@excontainer'=>TRUE],
                'First name'=>['@tag'=>'input','@type'=>'text','@placeholder'=>'First name','@excontainer'=>TRUE],
                'Middle name'=>['@tag'=>'input','@type'=>'text','@default'=>'','@excontainer'=>TRUE],
                'Family name'=>['@tag'=>'input','@type'=>'text','@placeholder'=>'Family name','@excontainer'=>TRUE],
                'Gender'=>['@function'=>'select','@options'=>[''=>'','male'=>'male','female'=>'female','divers'=>'divers'],'@default'=>'','@excontainer'=>TRUE],
                'Language'=>['@function'=>'select','@options'=>['en'=>'English','de'=>'German','es'=>'Spanish','fr'=>'French'],'@default'=>'en','@excontainer'=>TRUE],
                'Email'=>['@tag'=>'input','@type'=>'email','@filter'=>FILTER_SANITIZE_EMAIL,'@default'=>'','@placeholder'=>'e.g. info@company.com','@excontainer'=>TRUE],
                'Phone'=>['@tag'=>'input','@type'=>'tel','@default'=>'','@placeholder'=>'e.g. +49 89 1234567','@excontainer'=>TRUE],
                'Mobile'=>['@tag'=>'input','@type'=>'tel','@default'=>'','@placeholder'=>'e.g. +49 160 1234567','@excontainer'=>TRUE],
                'Fax'=>['@tag'=>'input','@type'=>'tel','@default'=>'','@excontainer'=>TRUE],
                'Save'=>['@tag'=>'button','@value'=>'save','@element-content'=>'Save','@default'=>'save'],
                ],
            'Address'=>[
                'Company'=>['@tag'=>'input','@type'=>'text','@default'=>'','@excontainer'=>TRUE],
                'Department'=>['@tag'=>'input','@type'=>'text','@default'=>'','@placeholder'=>'e.g. Patent Department','@excontainer'=>TRUE],
                'Street'=>['@tag'=>'input','@type'=>'text','@default'=>'','@excontainer'=>TRUE],
                'House number'=>['@tag'=>'input','@type'=>'text','@default'=>'','@excontainer'=>TRUE],
                'Town'=>['@tag'=>'input','@type'=>'text','@default'=>'','@excontainer'=>TRUE],
                'Zip'=>['@tag'=>'input','@type'=>'text','@default'=>'','@excontainer'=>TRUE],
                'State'=>['@tag'=>'input','@type'=>'text','@default'=>'','@excontainer'=>TRUE],
                'Country'=>['@tag'=>'input','@type'=>'text','@default'=>'','@excontainer'=>TRUE],
                'Country code'=>['@tag'=>'input','@type'=>'text','@default'=>'','@excontainer'=>TRUE],
                'Save'=>['@tag'=>'button','@value'=>'save','@element-content'=>'Save','@default'=>'save'],
                ],
            'Misc'=>[
                'Timezone'=>['@function'=>'select','@options'=>\SourcePot\Datapool\Root::TIMEZONES,'@default'=>\SourcePot\Datapool\Root::USER_TIMEZONE_TEMPLATE,'@excontainer'=>TRUE],
                'My reference'=>['@tag'=>'input','@type'=>'text','@default'=>'','@placeholder'=>'e.g. Invoice processing','@excontainer'=>TRUE],
                'My tags'=>['@tag'=>'input','@type'=>'text','@default'=>'','@placeholder'=>'e.g. Schwarzheide, London, München','@excontainer'=>TRUE],
                'Save'=>['@tag'=>'button','@value'=>'save','@element-content'=>'Save','@default'=>'save'],
            ],
        ],    
        'Login'=>['@function'=>'getLoginFormHtml','@isApp'=>'&#8688;','@hideKeys'=>TRUE,'@hideCaption'=>TRUE,'@class'=>'SourcePot\Datapool\Components\Login'],
        'Icon etc.'=>['@function'=>'entryControls','@isApp'=>'&#9752;','@hideHeader'=>TRUE,'@hideKeys'=>TRUE,'@hideCaption'=>FALSE,'@hideDelete'=>TRUE],
        'Style'=>['@class'=>'SourcePot\Datapool\Foundation\Backbone','@function'=>'styleClassSelector','@isApp'=>'&#9874;','@hideHeader'=>TRUE,'@hideKeys'=>TRUE,'@hideCaption'=>FALSE,'@hideDelete'=>TRUE],
        'My search interests'=>['@function'=>'selectClassesImplementingInterface','@class'=>'SourcePot\Datapool\Tools\HTMLbuilder','@interface'=>'SourcePot\Datapool\Interfaces\Haystack','@element-content'=>'Attention: you need to logout and login again to apply changes','@isApp'=>'🔍','@hideKeys'=>TRUE,'@hideCaption'=>TRUE],
        'My user rols'=>['@class'=>__CLASS__,'@function'=>'getUserRolesString','@default'=>1,'@Write'=>'ADMIN_R','@Read'=>'ALL_REGISTERED_R','@key'=>'myRoles','@isApp'=>'&#9823;&#9817;&#9823;','@hideKeys'=>TRUE,'@hideCaption'=>TRUE],
        'Privileges'=>['@function'=>'setAccessByte','@default'=>1,'@Write'=>'ADMIN_R','@Read'=>'ADMIN_R','@key'=>'Privileges','@isApp'=>'&#9888;','@hideKeys'=>TRUE,'@hideCaption'=>TRUE,'@class'=>'SourcePot\Datapool\Tools\HTMLbuilder'],
        'App credentials'=>['@function'=>'clientAppCredentialsForm','@Write'=>'ALL_CONTENTADMIN_R','@Read'=>'ALL_CONTENTADMIN_R','@key'=>'Content','@isApp'=>'&#128274;','@hideKeys'=>TRUE,'@hideCaption'=>TRUE,'@class'=>'SourcePot\Datapool\Foundation\ClientAccess'],
        'Map'=>['@function'=>'getMapHtml','@class'=>'SourcePot\Datapool\Tools\GeoTools','@default'=>'','@style'=>[]],
    ];

    private $userRoles=[
        'Content'=>[
            0=>['Value'=>1,'Name'=>'Public','isAdmin'=>FALSE,'isPublic'=>TRUE,'Description'=>'Everybody not logged in'],
            1=>['Value'=>2,'Name'=>'Registered','isAdmin'=>FALSE,'isPublic'=>TRUE,'Description'=>'Everybody registered'],
            2=>['Value'=>4,'Name'=>'Member','isAdmin'=>FALSE,'isPublic'=>FALSE,'Description'=>'Member state'],
            3=>['Value'=>8,'Name'=>'Business','isAdmin'=>FALSE,'isPublic'=>FALSE,'Description'=>'Business'],
            4=>['Value'=>16,'Name'=>'Cases','isAdmin'=>FALSE,'isPublic'=>FALSE,'Description'=>'Cases'],
            5=>['Value'=>32,'Name'=>'Education','isAdmin'=>FALSE,'isPublic'=>FALSE,'Description'=>'Education'],
            6=>['Value'=>64,'Name'=>'Investments','isAdmin'=>FALSE,'isPublic'=>FALSE,'Description'=>'Investments'],
            7=>['Value'=>128,'Name'=>'Accounts','isAdmin'=>FALSE,'isPublic'=>FALSE,'Description'=>'Accounts'],
            8=>['Value'=>256,'Name'=>'Friends (uk)','isAdmin'=>FALSE,'isPublic'=>FALSE,'Description'=>'Friends (uk)'],
            9=>['Value'=>512,'Name'=>'Friends (de)','isAdmin'=>FALSE,'isPublic'=>FALSE,'Description'=>'Friends (de)'],
            10=>['Value'=>1024,'Name'=>'Sentinel','isAdmin'=>FALSE,'isPublic'=>FALSE,'Description'=>'Sentinel access'],
            11=>['Value'=>2048,'Name'=>'Family (uk)','isAdmin'=>FALSE,'isPublic'=>FALSE,'Description'=>'Family (uk)'],
            12=>['Value'=>4096,'Name'=>'Family (de)','isAdmin'=>FALSE,'isPublic'=>FALSE,'Description'=>'Family (de)'],
            13=>['Value'=>8192,'Name'=>'Parents','isAdmin'=>FALSE,'isPublic'=>FALSE,'Description'=>'Parents'],
            14=>['Value'=>16384,'Name'=>'Config admin','isAdmin'=>TRUE,'isPublic'=>FALSE,'Description'=>'Configuration admin'],
            15=>['Value'=>32768,'Name'=>'Admin','isAdmin'=>TRUE,'isPublic'=>FALSE,'Description'=>'Administrator']
        ],
        'Type'=>'array',
        'Read'=>'ALL_R',
        'Write'=>'ADMIN_R',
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
        $this->userRoles();
        // check database user entry definition 
        $this->oc['SourcePot\Datapool\Foundation\Definitions']->addDefintion(__CLASS__,self::DEFINITION);
        // add calendar placeholder
        $this->oc['SourcePot\Datapool\Root']->addPlaceholder('{{Owner}}',$this->oc['SourcePot\Datapool\Root']->getCurrentUserEntryId());
    }
    
    public function getEntryTable():string
    {
        return $this->entryTable;
    }

    public function getEntryTemplate():array
    {
        return $this->entryTemplate;
    }
    
    public function userRoles():array
    {
        $entry=$this->userRoles;
        $entry['Class']=__CLASS__;
        $entry['EntryId']=__FUNCTION__;
        $this->userRoles=$this->oc['SourcePot\Datapool\Foundation\Filespace']->entryByIdCreateIfMissing($entry,TRUE);
        return $this->userRoles;
    }
    
    public function getUserRoles(bool $asOptions=FALSE):array
    {
        if ($asOptions){
            $options=[];
            foreach($this->userRoles['Content'] as $userRole){
                $options[$userRole['Value']]=$userRole['Name'];
            }
            return $options;
        } else {
            return $this->userRoles['Content'];
        }
    }
    
    public function getUserRolesString(array $user):string
    {
        $user['class']='';
        $user['matrix']=[];
        $privileges=$user['Privileges']??$user['selector']['Privileges']??[];
        foreach($this->userRoles['Content'] as $index=>$rolArr){
            if ((intval($privileges) & $rolArr['Value'])>0){
                $user['matrix'][$index]=['Role'=>$rolArr['Name']];
            }
        }
        return $this->oc['SourcePot\Datapool\Tools\HTMLbuilder']->table($user);
    }
    
    public function unifyEntry(array $entry,bool $addDefaults=FALSE):array
    {
        $entry['Source']=$this->entryTable;
        if (empty($entry['Content']['Contact details']['Email']) && !empty($entry['Email']) && $addDefaults){
            $entry['Content']['Contact details']['Email']=$entry['Email'];
        }
        if (empty($entry['Params']['User registration']['Email']) && !empty($entry['Content']['Contact details']['Email'])){
            $entry['Params']['User registration']['Email']=$entry['Content']['Contact details']['Email'];
        }
        $entry['Group']=(($entry['Group']??'')!=='Job' && ($entry['Group']??'')!=='Admin')?self::TARGET_USER_GROUP:$entry['Group'];
        if (isset($entry['Email'])){$entry['Folder']=$entry['Email'];}
        if ($addDefaults){
            $entry=$this->oc['SourcePot\Datapool\Foundation\Access']->addRights($entry,'ADMIN_R','ADMIN_R');
            $entry=$this->oc['SourcePot\Datapool\Foundation\Definitions']->definition2entry(self::DEFINITION,$entry,FALSE);
        }
        $entry['Name']=$this->userAbstract(['selector'=>$entry],3);
        return $entry;
    }
    
    private function initPsw(int $byteCount=16):string
    {
        return trim(base64_encode(random_bytes($byteCount)),'=');
    }
    
    public function initAdminAccount():bool
    {
        $noAdminAccountFound=empty($this->oc['SourcePot\Datapool\Foundation\Database']->getAdmins(TRUE));
        if ($noAdminAccountFound){
            $admin=[
                'Source'=>$this->entryTable,'Privileges'=>'ADMIN_R',
                'Group'=>'Admin',
                'Email'=>$this->oc['SourcePot\Datapool\Foundation\Backbone']->getSettings('emailWebmaster'),
                'Password'=>$this->initPsw(),
            ];
            $admin['Owner']=$admin['EntryId']=$this->oc['SourcePot\Datapool\Foundation\Access']->emailId($admin['Email']?:'');
            $admin['LoginId']=$this->oc['SourcePot\Datapool\Foundation\Access']->loginId($admin['Password']?:'');
            $admin['Content']['Contact details']=['First name'=>'System','Family name'=>'Admin account'];
            $admin=$this->oc['SourcePot\Datapool\Foundation\Database']->insertEntry($admin,TRUE);
            // Save init admin details to protected setup space
            $adminFile=['Class'=>__CLASS__,'EntryId'=>__FUNCTION__];
            $adminFile['Content']['Admin email']=$admin['Email'];
            $adminFile['Content']['Admin password']=$admin['Password'];
            $this->oc['SourcePot\Datapool\Foundation\Filespace']->insertEntry($adminFile,TRUE);
            $this->oc['logger']->log('alert','No admin account found. I have created a new admin account, the credentials can be found in ..\\setup\\User\\'.__FUNCTION__.'.json');    
            return TRUE;
        }
        return FALSE;
    }
    
    public function initJobAccount():bool
    {
        $noJobAccountFound=empty($this->oc['SourcePot\Datapool\Foundation\Database']->hasEntry(['Source'=>$this->getEntryTable(),'Group'=>'Job'],TRUE));
        if ($noJobAccountFound){
            $this->oc['SourcePot\Datapool\Foundation\Database']->resetStatistic();
            $job=[
                'Source'=>$this->entryTable,
                'Group'=>'Job',
                'Email'=>$this->oc['SourcePot\Datapool\Foundation\Backbone']->getSettings('emailJob'),
                'Password'=>$this->initPsw(32),
                'Privileges'=>'REGISTERED_R',
            ];
            $job['Owner']=$job['EntryId']='job_'.$this->oc['SourcePot\Datapool\Foundation\Access']->emailId($job['Email']?:'');
            $job['LoginId']=$this->oc['SourcePot\Datapool\Foundation\Access']->loginId($job['Password']?:'');
            $job['Content']['Contact details']=['First name'=>'System','Family name'=>'Job account','Email'=>$job['Email']];
            $job=$this->oc['SourcePot\Datapool\Foundation\Database']->insertEntry($job,TRUE);
            if (empty($this->oc['SourcePot\Datapool\Foundation\Database']->getStatistic('inserted'))){
                // failed to create account
                $this->oc['logger']->log('alert','Failed to create missing job account');
            } else {
                // success
                $this->oc['logger']->log('notice','Created missing job account');
            }
            return TRUE;
        }
        return FALSE;
    }
    
    public function userAbstract(array|string $arr=[],int $template=0):string
    {
        // recover user
        if (empty($arr)){
            $user=$this->oc['SourcePot\Datapool\Root']->getCurrentUser();
        } else if (!is_array($arr)){
            $user=['Source'=>$this->entryTable,'EntryId'=>trim($arr)];
        } else if (isset($arr['selector'])){
            $user=$arr['selector'];
        } else {
            $user=$arr;
        }
        if (!isset($user['Content'])){
            $user=$this->oc['SourcePot\Datapool\Foundation\Database']->entryById($user,($template<4)?TRUE:FALSE);
            if (empty($user)){
                return '&#9823;';
            }
        }
        $user['ICON']=$this->oc['SourcePot\Datapool\Tools\MediaTools']->getIcon(['selector'=>$user,'returnHtmlOnly'=>TRUE]);
        // template selection
        $S=\SourcePot\Datapool\Root::ONEDIMSEPARATOR;
        if ($template===0){
            $abstract='{{Content'.$S.'Contact details'.$S.'First name}}';
        } else if ($template===1){
            $abstract='{{Content'.$S.'Contact details'.$S.'First name}} {{Content'.$S.'Contact details'.$S.'Family name}}';
        } else if ($template===2){
            $abstract='{{ICON}} <p class="user-abstract">{{Content'.$S.'Contact details'.$S.'First name}} {{Content'.$S.'Contact details'.$S.'Family name}}</p>';
        } else if ($template===3){
            $abstract='{{Content'.$S.'Contact details'.$S.'Family name}}, {{Content'.$S.'Contact details'.$S.'First name}}';
        } else if ($template===4){
            $abstract='{{Content'.$S.'Contact details'.$S.'Family name}}, {{Content'.$S.'Contact details'.$S.'First name}} ({{Content'.$S.'Contact details'.$S.'Email}})';
        } else if ($template===5){
            $abstract='{{Content'.$S.'Contact details'.$S.'Family name}}, {{Content'.$S.'Contact details'.$S.'First name}} ({{Content'.$S.'Address'.$S.'Town}})';
        } else if ($template===6){
            $abstract='{{Content'.$S.'Contact details'.$S.'First name}} {{Content'.$S.'Contact details'.$S.'Family name}} <{{Content'.$S.'Contact details'.$S.'Email}}>';
        } else if ($template===7){
            $abstract='{{Content'.$S.'Contact details'.$S.'Email}}';
        } else if ($template===8){
            $abstract='{{Content'.$S.'Contact details'.$S.'Phone}}';
        } else if ($template===9){
            $abstract='{{Content'.$S.'Contact details'.$S.'Mobile}}';
        } else if ($template===10){
            $abstract='{{ICON}}';
        }
        // compile html, template 2 and wrapped results are html, all other templates are plain text
        $isHtml=$template===2 || !empty($arr['wrapResult']);
        $abstract=$this->template2string($abstract??'',$user,$isHtml);
        if (!empty($arr['wrapResult'])){
            $wrapper=$arr['wrapResult'];
            $wrapper['element-content']=$abstract;
            $wrapper['keep-element-content']=TRUE;
            $abstract=$this->oc['SourcePot\Datapool\Tools\HTMLbuilder']->element($wrapper);
        }
        return $abstract;
    }
    
    private function template2string(string $template='Hello {{key}}...',array $arr=['key'=>'world'],bool $isHtml=FALSE):string
    {
        // add content
        $flatArr=$this->oc['SourcePot\Datapool\Tools\MiscTools']->arr2flat($arr);
        // single pass, i.e. placeholders within the values are not replaced, unknown placeholders are removed
        $template=preg_replace_callback('/{{([^}]+)}}/',function(array $match) use ($flatArr,$isHtml):string{
            $value=strval($flatArr[$match[1]]??'');
            // the icon is html already
            return ($isHtml && $match[1]!=='ICON')?htmlspecialchars($value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8'):$value;
        },$template);
        $template=trim($template,' ,;.|');
        return $template;
    }

    public function ownerAbstract(array $arr):string
    {
        $template=intval($arr['selector']['template']??2);
        $html=$this->userAbstract($arr['selector']['Owner']??\SourcePot\Datapool\Root::NULL_STRING,$template);
        if ($template!==2 && $template!==10){
            // plain text templates
            $html=htmlspecialchars($html,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8',FALSE);
        }
        $arr['tag']='div';
        $arr['element-content']=$html;
        $arr['keep-element-content']=TRUE;
        $html=$this->oc['SourcePot\Datapool\Tools\HTMLbuilder']->element($arr);
        return $html;
    }
    
    public function userAccountForm(array $arr):array
    {
        $arr['html']=$arr['html']??'';
        if (isset($arr['selector']['EntryId'])){
            $arr['selector']=$this->oc['SourcePot\Datapool\Foundation\Database']->entryById($arr['selector'],TRUE);
            $arr['html'].=$this->oc['SourcePot\Datapool\Foundation\Definitions']->entry2form($arr['selector']);
        } else {
            $arr['html'].='Please select a user...';
        }
        return $arr;
    }

    public function newlyRegisteredUserLogin(array $user):array
    {
        $user['Owner']=$user['EntryId'];
        $user['Privileges']='REGISTERED_R';
        $user=$this->oc['SourcePot\Datapool\Foundation\Database']->insertEntry($user);
        // log in with the user as stored in the database, the same as a regular login does
        $storedUser=$this->oc['SourcePot\Datapool\Foundation\Database']->entryById(['Source'=>$user['Source']??$this->entryTable,'EntryId'=>$user['EntryId']??''],TRUE);
        if (empty($storedUser)){
            return [];
        }
        $this->loginUser($storedUser);
        return $storedUser;
    }
    
    public function loginUser(array $user):void
    {
        $this->oc['SourcePot\Datapool\Root']->updateCurrentUser($user);
        $currentUser=$this->oc['SourcePot\Datapool\Root']->getCurrentUser();
        $this->oc['logger']->log('info','Logged in "{userName}" at {dateTime}',['userName'=>$currentUser['Name'],'dateTime'=>$this->oc['SourcePot\Datapool\Tools\MiscTools']->getDateTime('now','','','Y-m-d H:i:s (e)')]);    
    }
    
    public function getUserOptions(array $selector=[],string $flatContactDetailsKey=''):array
    {
        $selector['Source']=$this->entryTable;
        $options=[];
        $currentUser=$this->oc['SourcePot\Datapool\Root']->getCurrentUser();
        foreach($this->oc['SourcePot\Datapool\Foundation\Database']->entryIterator($selector,TRUE,'Read') as $user){
            // return only users with matching Privileges
            if ((intval($currentUser['Privileges']) & intval($user['Privileges']))===0){
                continue;
            }
            // remove non-user entries
            if (!isset($user['Content']['Contact details'])){
                continue;
            }
            $options[$user['EntryId']]=($user['Content']['Contact details']['Family name']??'?').', '.($user['Content']['Contact details']['First name']??'?');
            if (!empty($flatContactDetailsKey)){
                $flatUser=$this->oc['SourcePot\Datapool\Tools\MiscTools']->arr2flat($user);
                if (!empty($flatUser[$flatContactDetailsKey])){
                    $options[$user['EntryId']].=' ('.$flatUser[$flatContactDetailsKey].')';
                }
            }
        }
        asort($options);
        return $options;
    }

    public function userStatusLog():void
    {
        if ($this->oc['SourcePot\Datapool\Foundation\Access']->hasRights([],'ALL_MEMBER_R')){
            $onlineUser=$this->oc['SourcePot\Datapool\Root']->getCurrentUser();
            $onlineUser['Group']='Status';
            $onlineUser['LoginId']='online';
            $onlineUser['Privileges']=1;
            $onlineUser['Owner']='SYSTEM';
            $onlineUser['EntryId']='online_'.$onlineUser['EntryId'];
            $onlineUser['Expires']=$this->oc['SourcePot\Datapool\Tools\MiscTools']->getDateTime('now','P2D');
            $onlineUser['Content']['timestamp']=time();
            $onlineUser['Content']['location']='';
            $onlineUser=$this->oc['SourcePot\Datapool\Foundation\Database']->updateEntry($onlineUser,TRUE);
        } else {
            // no online log for public or registered user
        }
    }

    public function getActiveUser(array $arr):array
    {
        $presentArr=['callingClass'=>__CLASS__,'callingFunction'=>__FUNCTION__];
        $arr['html']=$arr['html']??'';
        foreach($this->oc['SourcePot\Datapool\Foundation\Database']->entryIterator(['Source'=>$arr['selector']['Source'],'EntryId'=>'online_%'],TRUE,'Read','Expires',FALSE) as $onlineUser){
            $backgroundColor=(time()-$onlineUser['Content']['timestamp']<60)?'var(--greenH)':((time()-$onlineUser['Content']['timestamp']<3660)?'var(--yellowH)':'var(--bgColorA)');
            $timeDiff=$this->oc['SourcePot\Datapool\Calendar\Calendar']->getTimeDiff('@'.time(),'@'.$onlineUser['Content']['timestamp']);
            // get user
            $userEntryId=str_replace('online_','',$onlineUser['EntryId']);
            $user=$this->oc['SourcePot\Datapool\Foundation\Database']->entryById(['Source'=>$this->entryTable,'EntryId'=>$userEntryId],TRUE);
            // user html - lat seen when...
            if (empty($timeDiff)){
                $onlineUser['Content']['lastSeenStr']='';
            } else {
                $lastSeenStr=$this->oc['SourcePot\Datapool\Foundation\Dictionary']->lng('Last seen');
                $lastSeenStr.=' '.$timeDiff.' ';
                $lastSeenStr.=$this->oc['SourcePot\Datapool\Foundation\Dictionary']->lng('ago');
                $onlineUser['Content']['lastSeenStr']=$lastSeenStr;
            }
            // user html - las see where
            $properties=$this->oc['SourcePot\Datapool\Foundation\Signals']->getSignalProperties('SourcePot\Datapool\Tools\GeoTools','updateUserLocationHook','Geo '.$user['EntryId']);
            if (!empty($properties['lastValue']['address'])){
                $targetTimeZone=$this->oc['SourcePot\Datapool\Root']->getUserTimezone();
                $lastSeenLocation=$this->oc['SourcePot\Datapool\Foundation\Dictionary']->lng('Last known location');
                $lastSeenLocation.=': '.$properties['lastValue']['address'].' [';
                if (!empty($properties['lastValue']['alt'])){
                    $lastSeenLocation.=$this->oc['SourcePot\Datapool\Foundation\Dictionary']->lng('Altitude');
                    $lastSeenLocation.=': '.intval($properties['lastValue']['alt']).'m, ';
                }
                $lastSeenLocation.=$this->oc['SourcePot\Datapool\Foundation\Dictionary']->lng('Recorded');
                $lastSeenLocation.=': '.$this->oc['SourcePot\Datapool\Tools\MiscTools']->getDateTime('@'.$properties['maxTimeStamp'],'','','Y-m-d H:i:s',$targetTimeZone).', '.$targetTimeZone.']';
                $onlineUser['Content']['lastSeenLocation']=$lastSeenLocation;
            }
            // present user
            $presentArr['selector']=$onlineUser;
            $textHtml=$this->oc['SourcePot\Datapool\Tools\HTMLbuilder']->presentEntry($presentArr);
            $userHtml=$this->oc['SourcePot\Datapool\Tools\MediaTools']->getIcon(['selector'=>$user,'returnHtmlOnly'=>TRUE]);
            $userHtml.=$this->oc['SourcePot\Datapool\Tools\HTMLbuilder']->element(['tag'=>'div','element-content'=>$textHtml,'keep-element-content'=>TRUE,'class'=>'widget-entry-content-wrapper']);
            // html wrapper
            $style=['border-left'=>'1vw solid '.$backgroundColor];
            $arr['html'].=$this->oc['SourcePot\Datapool\Tools\HTMLbuilder']->element(['tag'=>'div','element-content'=>$userHtml,'keep-element-content'=>TRUE,'class'=>'widget-entry-wrapper','style'=>$style]);
        }
        $arr['html']=$arr['html']?:$this->oc['SourcePot\Datapool\Tools\HTMLbuilder']->element(['tag'=>'h2','element-content'=>'No active user detected...']);
        return $arr;
    }

    public function getHomeAppWidget(string $name):array
    {
        $element=['element-content'=>''];
        $element['element-content'].=$this->oc['SourcePot\Datapool\Tools\HTMLbuilder']->element(['tag'=>'h1','element-content'=>'Active user','keep-element-content'=>TRUE]);
        $selector=['Source'=>$this->entryTable,'EntryId'=>'online_%','disableAutoRefresh'=>FALSE];
        $element['element-content'].=$this->oc['SourcePot\Datapool\Foundation\Container']->container('Active user '.__CLASS__.__FUNCTION__,'generic',$selector,['method'=>'getActiveUser','classWithNamespace'=>__CLASS__],['style'=>['width'=>'99vw','border'=>'none','padding'=>'0px']]);
        return $element;
    }
    
    public function getHomeAppInfo():string
    {
        return 'This widget displays a list of currently <b>logged-in users</b> and <b>resently logged-in users</b>.';
    }
    
}
?>