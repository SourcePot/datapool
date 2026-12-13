<?php
/*
* This file is part of the Datapool package.
* @package Datapool
* @author Carsten Wallenhauer <admin@datapool.info>
* @copyright 2023 to today Carsten Wallenhauer
* @license https://www.gnu.org/licenses/agpl-3.0.html AGPL-v3
*/
declare(strict_types=1);

namespace SourcePot\Datapool\Forum;

class Forum implements \SourcePot\Datapool\Interfaces\App,\SourcePot\Datapool\Interfaces\Haystack{
    
    private const APP_ACCESS='ALL_MEMBER_R';
    private const RECENT_ENTRIES_DAYS=90; // "Past ... days" selection, shown when no year is selected
    
    private $oc;
    
    private $entryTable='';
    private $entryTemplate=[
        'Read'=>['type'=>'SMALLINT UNSIGNED','value'=>'ALL_MEMBER_R','Description'=>'All members can read forum entries'],                    
        'Write'=>['type'=>'SMALLINT UNSIGNED','value'=>'ALL_CONTENTADMIN_R','Description'=>'All admins can edit forum entries'],
    ];
    
    public $definition=[
        'Content'=>[
            'Message'=>[
                '@tag'=>'textarea','@placeholder'=>'e.g. This was a great day 😁','@rows'=>'10','@cols'=>'50','@minlength'=>'1','@default'=>'','@filter'=>FILTER_DEFAULT,'@id'=>'newforumentry','@hideKeys'=>TRUE,'@style'=>['font-size'=>'1.2rem'],
            ],
            '@hideCaption'=>FALSE,
        ],
        'Attachment'=>['@tag'=>'input','@type'=>'file','@default'=>'','@hideKeys'=>TRUE],
        'Preview'=>['@function'=>'preview','@Write'=>'ADMIN_R','@hideKeys'=>TRUE],
        '@hideHeader'=>TRUE,
    ];
                            
    public function __construct($oc)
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
        // complete defintion
        $this->definition['Send']=['@tag'=>'button','@key'=>['save'],'@element-content'=>'Send','@hideKeys'=>TRUE];
        $this->oc['SourcePot\Datapool\Foundation\Definitions']->addDefintion(__CLASS__,$this->definition);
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
            return ['Category'=>'Forum','Emoji'=>'&#9993;','Label'=>'Forum','Read'=>self::APP_ACCESS,'Class'=>__CLASS__];
        } else {
            [$arr,$selectedYear]=$this->addYearSelector2menu($arr);
            $entryHtml=$this->newEntryHtml();
            $entryHtml.=$this->loadForumEntries($selectedYear);
            $arr['toReplace']['{{content}}']=$entryHtml;
            return $arr;
        }
    }
    
    /**
    * Adds the year selector to the menu bar and returns [$arr, selected year]. An empty year selects the recent entries.
    */
    private function addYearSelector2menu(array $arr):array
    {
        $selectedYear=$this->oc['SourcePot\Datapool\Tools\NetworkTools']->getPageStateByKey(__CLASS__,'Year','');
        $formData=$this->oc['SourcePot\Datapool\Foundation\Element']->formProcessing(__CLASS__,__FUNCTION__);
        if (isset($formData['cmd']['select'])){
            $selectedYear=$this->oc['SourcePot\Datapool\Tools\NetworkTools']->setPageStateByKey(__CLASS__,'Year',$formData['val']['Year']??'');
        }
        // get selector
        $options=[''=>'Past '.self::RECENT_ENTRIES_DAYS.' days'];
        $startYear=intval(date('Y'));
        for($year=$startYear;$year>$startYear-10;$year--){
            $options[$year]='Year '.$year;
        }
        $arr['toReplace']['{{firstMenuBarExt}}']=$this->oc['SourcePot\Datapool\Tools\HTMLbuilder']->select(['options'=>$options,'selected'=>$selectedYear,'key'=>['Year'],'hasSelectBtn'=>TRUE,'class'=>'menu','callingClass'=>__CLASS__,'callingFunction'=>__FUNCTION__]);
        return [$arr,strval($selectedYear)];
    }
    
    private function newEntryHtml()
    {
        // the form always starts with a new entry, unifyEntry() files it in folder "Sent"
        $forumEntry=['Source'=>$this->entryTable,'Owner'=>$this->oc['SourcePot\Datapool\Root']->getCurrentUserEntryId()];
        $forumEntry=$this->oc['SourcePot\Datapool\Foundation\Database']->unifyEntry($forumEntry,TRUE);
        $forumEntry['File upload extract archive']=FALSE;
        $forumEntry['File upload extract email parts']=FALSE;
        $html=$this->oc['SourcePot\Datapool\Foundation\Definitions']->entry2form($forumEntry,FALSE);
        $html.=$this->oc['SourcePot\Datapool\Foundation\Container']->container('Emojis for '.__FUNCTION__,'generic',['Source'=>$this->entryTable,'disableAutoRefresh'=>TRUE],['method'=>'emojis','classWithNamespace'=>'SourcePot\Datapool\Tools\HTMLbuilder','target'=>'newforumentry'],['style'=>['clear'=>'both','margin'=>'1rem','width'=>'auto']]);
        $html=$this->oc['SourcePot\Datapool\Tools\HTMLbuilder']->app(['html'=>$html,'icon'=>'&#9993;','class'=>'forum']);
        return $html;
    }
    
    private function loadForumEntries(string $selectedYear):string
    {
        $forumSelector=['Source'=>$this->entryTable,'Folder'=>'Sent'];
        if (!empty($selectedYear)){
            $forumSelector['Date']=$selectedYear.'-%';
        } else {
            $forumSelector['Date>']=$this->oc['SourcePot\Datapool\Tools\MiscTools']->getDateTime('@'.strval(time()-self::RECENT_ENTRIES_DAYS*86400));
        }
        $html='';
        $waiting=$this->oc['SourcePot\Datapool\Foundation\Element']->element(['tag'=>'div','element-content'=>'','keep-element-content'=>TRUE,'class'=>'container-busy','style'=>['position'=>'relative','display'=>'unset','width'=>'100vw','height'=>'20vh']]);
        foreach($this->oc['SourcePot\Datapool\Foundation\Database']->entryIterator($forumSelector,FALSE,'Read','Date',FALSE) as $entry){
            $html.=$this->oc['SourcePot\Datapool\Foundation\Element']->element(['tag'=>'div','element-content'=>$waiting,'keep-element-content'=>TRUE,'function'=>'loadEntry','source'=>$entry['Source'],'entry-id'=>$entry['EntryId'],'class'=>'forum','style'=>['clear'=>'none']]);
            $html.=$this->oc['SourcePot\Datapool\Foundation\Container']->container('Comments for '.$entry['EntryId'],'generic',$entry,['method'=>'comments','classWithNamespace'=>'SourcePot\Datapool\Foundation\Container'],['class'=>'comment','style'=>[]]);
        }
        return $html;
    }
    
    public function unifyEntry($forumEntry)
    {
        $user=$this->oc['SourcePot\Datapool\Root']->getCurrentUser();
        $forumEntry['Group']=$user['Privileges'];
        $forumEntry['Folder']='Sent';
        $forumEntry['Date']=(empty($forumEntry['Date']))?($this->oc['SourcePot\Datapool\Tools\MiscTools']->getDateTime()):$forumEntry['Date'];
        $forumEntry['Name']=(empty($forumEntry['Content']['Message']))?'&#9998;':substr($forumEntry['Content']['Message'],0,30);
        return $forumEntry;
    }

    /******************************************************************************************************************************************
    * Haystack interface
    */

    public function query(string $query, int $limit=10, array $tags=[], string $language=''):array
    {
        // search the message and the file data, newest first; an entry matching both is returned once
        $entries=[];
        foreach(['Content','Params'] as $column){
            $selector=['Source'=>$this->entryTable,$column=>'%'.$query.'%'];
            foreach($this->oc['SourcePot\Datapool\Foundation\Database']->entryIterator($selector,FALSE,'Read','Date',FALSE,$limit) as $entry){
                if (isset($entries[$entry['EntryId']])){continue;}
                $entry['sample']=$this->oc['SourcePot\Datapool\Foundation\Haystack']->getQuerySampleText($entry,$column,$query);
                $entries[$entry['EntryId']]=$entry;
            }
        }
        return array_values($entries);
    }
}
?>