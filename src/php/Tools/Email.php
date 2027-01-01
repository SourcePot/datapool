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

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\SMTP;
use PHPMailer\PHPMailer\Exception;
use DirectoryTree\ImapEngine\Mailbox;
use DirectoryTree\ImapEngine\FileMessage;
use Carbon\Carbon;

class Email implements \SourcePot\Datapool\Interfaces\Job,\SourcePot\Datapool\Interfaces\Transmitter,\SourcePot\Datapool\Interfaces\Receiver,\SourcePot\Datapool\Interfaces\HomeApp{

    // in seconds, emails of the last 7 days are read repeatedly
    private const ATTACHMENT_REGISTER_LIFETIME=2592000;
    private const ATTACHMENT_NAME_LIFETIME=31536000;

    private const CONTACT_FORM=[
        'Welcome'=>'Get in touch...',
        'Recipient'=>'Recipient (typically the administrator)',
        'Subject'=>'Subject options (Please seperate options by a line break)',
        'Recipient_missing'=>'Recipient missing! Access this widget as an administrator and select the recipient.',
        'From'=>'Your email address*',
        'Phone'=>'Your phone number',
        'Phone_placeholder'=>'+49...',
        'Message'=>'Message*',
        'Message_placeholder'=>'Enter your message here...',
        'Sent'=>'Thank you for your message',
        'Failed'=>'Sorry, your message could not be sent. Please try again later.',
        'Rate_limit'=>'Too many messages, please try again later.',
    ];

    // contact form: max. messages per hour from one IP address and in total
    private const CONTACT_FORM_LIMIT_PER_IP=3;
    private const CONTACT_FORM_LIMIT_TOTAL=20;
    private const CONTACT_FORM_RATE_FILE='contactFormRate.json';

    private const SMTP_PORTS=[
        25=>'25 (standard)',
        587=>'587 (secure submission with TLS)',
        465=>'465 (legacy secure SMTPS)',
        2525=>'2525 (alternative when others are blocked)'
    ];
    
    private const IMAP_PORTS=[
        143=>'143 (unencrypted or STARTTLS)',
        993=>'993 (OAuth, SSL)',
    ];

    private const AUTHENTIFICATION_ENCRYPTION=[
        'OAuth'=>'OAuth',
        'STARTTLS'=>'STARTTLS',
        'SSL'=>'SSL',
        'Unencrypted'=>'None',
    ];
    
    private const HTML_TEMPLATE='
        <!DOCTYPE html>
        <html>
        <head>
            <title>{{title}}</title>
            <style>
                *{font-family: -apple-system, system-ui, BlinkMacSystemFont, \'Segoe UI\', Roboto, \'Helvetica Neue\',\'Fira Sans\',Ubuntu,Oxygen,\'Oxygen Sans\',Cantarell,\'Droid Sans\',\'Apple Color Emoji\',\'Segoe UI Emoji\',\'Segoe UI Emoji\',\'Segoe UI Symbol\',\'Lucida Grande\',Helvetica,Arial, sans-serif;}
                h1{font-size:1.255em;}
                h2{font-size:1.125em;}
            </style>
        </head>
        <body>{{html}}</body>
        </html>
    ';

    private $oc=[];
    
    private $entryTable='';
    private $entryTemplate=[
        'Read'=>['type'=>'SMALLINT UNSIGNED','value'=>'ALL_MEMBER_R','Description'=>'This is the entry specific Read access setting. It is a bit-array.'],
        'Write'=>['type'=>'SMALLINT UNSIGNED','value'=>'ALL_CONTENTADMIN_R','Description'=>'This is the entry specific Read access setting. It is a bit-array.'],
    ];

    private const RECEIVER_DEF=[
        'Type'=>['@tag'=>'p','@default'=>'settings receiver','@Read'=>'NO_R'],
        'Content'=>[
            'EntryId'=>['@tag'=>'p','@default'=>'','@excontainer'=>TRUE],
            'Enabled'=>['@function'=>'select','@options'=>['No','Yes'],'@value'=>0,'@excontainer'=>TRUE],
            'Email account folder'=>['@tag'=>'input','@type'=>'text','@default'=>'','placeholder'=>'e.g. Bills/Energy','title'=>'If empty, the inbox is selcted','@excontainer'=>TRUE],
            'User'=>['@tag'=>'input','@type'=>'text','@default'=>'john@doe.com','@excontainer'=>TRUE],
            'Password'=>['@tag'=>'input','@type'=>'password','@default'=>'','@excontainer'=>TRUE],
            'IMAP server'=>['@tag'=>'input','@type'=>'text','@default'=>'smtp.strato.de','@excontainer'=>TRUE],
            'Security'=>['@function'=>'select','@options'=>self::AUTHENTIFICATION_ENCRYPTION,'@value'=>'STARTTLS','@excontainer'=>TRUE],
            'Validate certificate'=>['@function'=>'select','@options'=>['No','Yes'],'@value'=>1,'@excontainer'=>TRUE],
            'Port'=>['@function'=>'select','@options'=>self::IMAP_PORTS,'@value'=>993,'@excontainer'=>TRUE],
            'Timeout'=>['@tag'=>'input','@type'=>'number','@default'=>30,'@excontainer'=>TRUE],
            'Proxy [array json-encoded]'=>['@tag'=>'input','@type'=>'text','@default'=>'','@excontainer'=>TRUE],
            'Debug'=>['@function'=>'select','@options'=>['No','Yes'],'@value'=>0,'@excontainer'=>TRUE],
            'Save'=>['@tag'=>'button','@value'=>'save','@element-content'=>'Save','@default'=>'save'],
            ],
        ];

    private const TRANSMITTER_DEF=[
        'Type'=>['@tag'=>'p','@default'=>'settings transmitter','@Read'=>'NO_R'],
        'Content'=>[
            'Enabled'=>['@function'=>'select','@options'=>['No','Yes'],'@value'=>0,'@excontainer'=>TRUE],
            'Originator'=>['@tag'=>'input','@type'=>'text','@default'=>'Datapool','@excontainer'=>TRUE],
            'SMTP server'=>['@tag'=>'input','@type'=>'text','@default'=>'smtp.strato.de','@excontainer'=>TRUE],
            'Port'=>['@function'=>'select','@options'=>self::SMTP_PORTS,'@value'=>465,'@excontainer'=>TRUE],
            'Authentication method'=>['@function'=>'select','@options'=>['no_authentication'=>'No authentication','normal_password'=>'Normal password','encrypted_password'=>'Entcrypted password','keberos'=>'Keberos/GSSAPI','ntlm'=>'NTLM'],'@excontainer'=>TRUE],
            'User'=>['@tag'=>'input','@type'=>'text','@default'=>'','@excontainer'=>TRUE],
            'Password'=>['@tag'=>'input','@type'=>'password','@default'=>'','@excontainer'=>TRUE],
            'From'=>['@tag'=>'input','@type'=>'email','@title'=>'This field sets the email header "from" address. The mail provider might request this address to be regisztered with the user account.','@default'=>'john@doe.com','@excontainer'=>TRUE],
            'Save'=>['@tag'=>'button','@value'=>'save','@element-content'=>'Save','@default'=>'save'],
            ],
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
        $this->oc['SourcePot\Datapool\Foundation\Definitions']->addDefintion('!'.__CLASS__.'-rec',self::RECEIVER_DEF);
        $this->oc['SourcePot\Datapool\Foundation\Definitions']->addDefintion('!'.__CLASS__.'-tec',self::TRANSMITTER_DEF);
    }

    public function getEntryTable():string
    {
        return $this->entryTable;
    }
    
    public function getEntryTemplate():array
    {
        return $this->entryTemplate;
    }
    
    private $jobVarsOnError=NULL;

    public function getJobVarsOnError():?array
    {
        return $this->jobVarsOnError;
    }

    /**
    * Housekeeping method periodically executed by job.php (this script should be called once per minute through a CRON-job)
    * @param    string $vars Initial persistent data space
    * @return   array  Array Updateed persistent data space
    */
    public function job(array $vars):array
    {
        $savedInboxCount=count($vars['Inboxes']??[]);
        // one inbox per job run, the list is refilled when all inboxes are processed
        $vars['Inboxes']=array_values(array_filter($vars['Inboxes']??[],'is_string'));
        if (empty($vars['Inboxes'])){
            $selector=['Class'=>__CLASS__.'-rec'];
            foreach($this->oc['SourcePot\Datapool\Foundation\Filespace']->entryIterator($selector,TRUE,'Read') as $entry){
                $vars['Inboxes'][]=strval($entry['EntryId']);
            }
        }
        $vars['Inboxes to process']=count($vars['Inboxes']);
        if (!empty($vars['Inboxes'])){
            $inboxId=array_shift($vars['Inboxes']);
            // job vars are merged with the saved vars, surplus list items need to be set to NULL to be removed
            $vars['Inboxes']=array_pad($vars['Inboxes'],$savedInboxCount,NULL);
            $this->jobVarsOnError=$vars;
            $vars['Result']=$this->todaysEmails($inboxId);
            $vars['Inbox processed']=$inboxId;
        }
        return $vars;
    }
    
    /******************************************************************************************************************************************
    * DATASOURCE: Email receiver
    *
    * 'EntryId' ... arr-property selects the inbox
    * 
    */
    
    public function receive(string $inboxId):array
    {
        $result=$this->todaysEmails($inboxId);
        return $result;
    }
    
    public function receiverPluginHtml(array $arr):string
    {
        $html='';
        // add settings form
        $setting=$this->getReceiverSetting($arr['selector']['EntryId']);
        $settingsHtml=$this->oc['SourcePot\Datapool\Foundation\Definitions']->entry2form($setting,FALSE);
        $html.=$this->oc['SourcePot\Datapool\Tools\HTMLbuilder']->app(['html'=>$settingsHtml,'icon'=>'Settings']);
        // add meta data info
        $metaHtml=$this->getReceiverMeta($arr['selector']['EntryId']);
        $html.=$this->oc['SourcePot\Datapool\Tools\HTMLbuilder']->app(['html'=>$metaHtml,'icon'=>'Meta']);
        return $html;
    }
    
    public function receiverSelector(string $id):array
    {
        $Group='INBOX|'.preg_replace('/\W/','_',$id);
        return ['Source'=>$this->entryTable,'Group'=>$Group];
    }

    private function id2entrySelector($id,array $templateSelector=[]):array
    {
        $canvasElement=['Source'=>$this->oc['SourcePot\Datapool\Foundation\DataExplorer']->getEntryTable(),'EntryId'=>$id];
        $canvasElement=$this->oc['SourcePot\Datapool\Foundation\Database']->entryById($canvasElement,TRUE);
        if (isset($canvasElement['Content']['Selector'])){
            $canvasElement['Content']['Selector']['Group']=($canvasElement['Content']['Selector']['Group']??'')?:($templateSelector['Group']??'');
            $canvasElement['Content']['Selector']['Folder']=($canvasElement['Content']['Selector']['Folder']??'')?:($templateSelector['Folder']??'');
            $canvasElement['Content']['Selector']['Name']=($canvasElement['Content']['Selector']['Name']??'')?:($templateSelector['Name']??'');
            return $this->oc['SourcePot\Datapool\Tools\MiscTools']->arrRemoveEmpty($canvasElement['Content']['Selector']);
        } else {
            return [];
        }
    }
    
    private function getReceiverSetting($id)
    {
        $id=preg_replace('/\W/','_',$id);
        $setting=['Class'=>__CLASS__.'-rec','EntryId'=>$id];
        $setting['Content']=[
            'EntryId'=>$id,
            'Enabled'=>0,
            'User'=>'',
            'Password'=>'',
            'IMAP server'=>'imap.strato.de',
            'Security'=>'STARTTLS',
            'Port'=>143,
            'Validate certificate'=>1,
        ];
        return $this->oc['SourcePot\Datapool\Foundation\Filespace']->entryByIdCreateIfMissing($setting,TRUE);
    }

    private function receiverSetting2mailboxArr($id):array
    {
        $setting=$this->getReceiverSetting($id);
        $security=strval($setting['Content']['Security']??'STARTTLS');
        $encryptionAuthentication=match($security){
            'OAuth'=>['encryption'=>'ssl','authentication'=>'oauth'],
            'STARTTLS'=>['encryption'=>'starttls','authentication'=>'plain'],
            'SSL'=>['encryption'=>'ssl','authentication'=>'plain'],
            'Unencrypted'=>['encryption'=>NULL,'authentication'=>'plain'],
            default=>NULL,
        };
        if ($encryptionAuthentication===NULL){
            $this->oc['logger']->log('warning','"{class}→{function}()": unknown security setting "{security}" for inbox "{id}", STARTTLS is used instead.',['class'=>__CLASS__,'function'=>__FUNCTION__,'security'=>$security,'id'=>$id]);
            $encryptionAuthentication=['encryption'=>'starttls','authentication'=>'plain'];
        }
        $mailboxArr=[
            'Enabled'=>$setting['Content']['Enabled']??0,
            'port'=>$setting['Content']['Port'],
            'host'=>$setting['Content']['IMAP server'],
            'timeout'=>intval($setting['Content']['Timeout']??3),
            'debug'=>boolval($setting['Content']['Debug']??FALSE),
            'username'=>$setting['Content']['User']??'',
            'password'=>$setting['Content']['Password']??'',
            'encryption'=>$encryptionAuthentication['encryption']??'',
            'validate_cert'=>boolval($setting['Content']['Validate certificate']??TRUE),
            'authentication'=>$encryptionAuthentication['authentication'],
            'proxy'=>json_decode($setting['Content']['Proxy [array json-encoded]']??'[]'),
            'Folder'=>$setting['Content']['Email account folder']??'',
        ];
        return $mailboxArr;
    }
    
    private function getReceiverMeta($inboxId):string
    {
        $mailboxArr=$this->receiverSetting2mailboxArr($inboxId);
        $folderName=$mailboxArr['Folder']?:'INBOX';
        if (empty($mailboxArr['Enabled'])){
            $matrix=['Notice'=>['Value'=>'Check settings, this mailbox is currently disabled']];
        } else {
            $mailbox=new Mailbox($mailboxArr);
            $matrix=[];
            try{
                $folders=$mailbox->folders()->get();
                foreach($folders as $folder){
                    foreach($folder->status() as $key=>$value){
                        $matrix[$folder->name()][$key]=$value;
                    }
                    if (stripos($folder->name(),$folderName)!==FALSE){
                        $matrix[$folder->name()]['trStyle']=['background-color'=>'var(--bgColorA)'];
                    }
                }
            } catch(\Throwable $e){
                $matrix['Error'][]=$e->getMessage();
            }
        }
        return $this->oc['SourcePot\Datapool\Tools\HTMLbuilder']->table(['matrix'=>$matrix,'hideHeader'=>FALSE,'hideKeys'=>FALSE,'keep-element-content'=>TRUE,'caption'=>'Account folder']);
    }

    private function todaysEmails($inboxId)
    {
        $context=['class'=>__CLASS__,'function'=>__FUNCTION__,'messages'=>0,'messageEntries'=>0,'alerts'=>'','errors'=>''];
        // get the mailbox
        $mailboxArr=$this->receiverSetting2mailboxArr($inboxId);
        if (empty($mailboxArr["Enabled"])){
            $context['notice']='Mailbox is not enabled, please check settings.';
            return $context;
        }
        try{
            $mailbox=new Mailbox($mailboxArr);
            if (empty($mailboxArr['Folder'])){
                $folder=$mailbox->inbox();
            } else {
                $folder=$mailbox->folders()->find($mailboxArr['Folder']);
            }
            if (empty($folder)){
                $context['notice']='Mailbox folder "'.$mailboxArr['Folder'].'" not found, please check settings.';
                return $context;
            }
            //create entry template
            $entry=$this->id2entrySelector($inboxId,['Folder'=>$mailboxArr['Folder']?:'INBOX']);
            $entry['Expires']=$this->oc['SourcePot\Datapool\Tools\MiscTools']->getDateTime('now','P10D');
            foreach($folder->messages()->since(Carbon::now()->subDays(7))->withHeaders()->withFlags()->withBody()->get() as $message){
                $messageInboxId=$mailboxArr['host'].$mailboxArr['username'].$message->uid();
                try{
                    $context=$this->messageObj2entries($entry,$message,$messageInboxId,$context);
                } catch(\Throwable $e){
                    // a single faulty message must not stop the processing of the inbox
                    $context['errors'].=(empty($context['errors'])?'':', ').$e->getMessage();
                    $this->oc['logger']->log('warning','"{class}→{function}()": message "{uid}" of inbox "{inbox}" skipped: "{error}".',['class'=>__CLASS__,'function'=>__FUNCTION__,'uid'=>$message->uid(),'inbox'=>$inboxId,'error'=>$e->getMessage()]);
                }
            }
        } catch(\Throwable $e){
            // e.g. server not reachable, login failed
            $context['errors']=$e->getMessage();
            $this->oc['logger']->log('warning','"{class}→{function}()": reading inbox "{inbox}" failed with "{errors}".',['class'=>__CLASS__,'function'=>__FUNCTION__,'inbox'=>$inboxId,'errors'=>$context['errors']]);
        }
        return $context;
    }

    public function outlook2entries(array $entry,string $msgFile,string $inboxId,array $context)
    {
        $parser = new \Opt\OLE\MsgParser($msgFile);
        $message = $parser->parse();
        // add header to entry
        $headers=$message->headers;
        if (!empty($headers['TRANSPORT_MESSAGE_HEADERS'])){
            $entry=$this->header2entry($entry,$headers['TRANSPORT_MESSAGE_HEADERS']??'');
            unset($headers['TRANSPORT_MESSAGE_HEADERS']);
        }
        $entry['Params']['Email']=array_merge($headers,$entry['Params']['Email']??[]);
        $entry['Params']['Email']['Inbox id']=$inboxId;
        // add content to entry
        $entry['Content']['Subject']=($headers['SUBJECT']??'')?:($headers['Subject']??'')?:'{Missing subject}';
        $entry['Content']['Message']=$message->body??'';
        $entry['Content']['File content']=$this->oc['SourcePot\Datapool\Tools\MiscTools']->stripTags($entry['Content']['Message']);
        $entry['attachments']=$message->attachments??[];
        $entry['html']=$message->html??'';
        $context=$this->mail2entry($entry,$message,$context);
        $context['messages']++;
        return $context;
    }
    
    public function msg2entries(array $entry,string $msg,string $inboxId,array $context):array
    {
        $message=new FileMessage($msg);
        return $this->messageObj2entries($entry,$message,$inboxId,$context);
    }

    private function messageObj2entries(array $entry,$message,$inboxId,$context):array
    {
        if (!empty($message)){
            $entry=$this->header2entry($entry,substr($message->__toString(),0,strpos($message->__toString(),"\r\n\r\n")));
            $entry['Params']['Email']['Inbox id']=$inboxId;
            // add content to entry
            $entry['Content']['Subject']=$message->subject()??'{Missing subject}';
            $entry['Content']['Message']=$message->text()?:($message->html()??'');
            $entry['Content']['File content']=$this->oc['SourcePot\Datapool\Tools\MiscTools']->stripTags($entry['Content']['Message']);
            $entry['attachments']=$message->attachments()??[];
            $entry['html']=$message->html()??'';
            $context=$this->mail2entry($entry,$message,$context);
            $context['messages']++;
        }
        return $context;
    }

    private function mail2entry(array $entry,$message,array $context):array
    {
        $id=($entry['message-id']??'')?:($this->oc['SourcePot\Datapool\Tools\MiscTools']->getHash($entry['Params']['Email'],TRUE));
        $nameBase=mb_substr($entry['Content']['Subject'],0,200).'... ('.$this->oc['SourcePot\Datapool\Tools\MiscTools']->getHash($id,TRUE);
        // message text entry
        $entry['Source']=$entry['Source']??$this->getEntryTable();
        $entry['Name']=$nameBase.') [text/plain]';
        $entry=$this->oc['SourcePot\Datapool\Tools\MiscTools']->addEntryId($entry,['Source','Group','Folder','Name'],'0','',FALSE);
        $this->oc['SourcePot\Datapool\Foundation\Database']->updateEntry($entry);
        $context['messageEntries']++;
        // message html entry
        if (!empty($entry['html'])){
            $entry['Name']=$nameBase.') [text/html]';
            $entry['fileName']='message.html';
            $entry['fileContent']=$entry['html'];
            $entry['Params']['File']['MIME-Type']='text/html';
            $entry['EntryId']=$this->registerAttachment($entry,$id.'|html')['entryId'];
            $this->oc['SourcePot\Datapool\Foundation\Filespace']->fileContent2entry($entry);
            $context['messageEntries']++;
        }
        // attachment entries
        $occurrences=[];
        foreach($entry['attachments'] as $attachment){
            $fileContent=$attachment->contents();
            $fileName=$attachment->filename();
            $contentIdHash=$this->oc['SourcePot\Datapool\Tools\MiscTools']->getHash($fileName.$fileContent,TRUE);
            $entry['fileName']=$fileName?:($contentIdHash.'.file');
            $entry['fileContent']=$fileContent;
            // the same file might be attached more than once
            $occurrences[$contentIdHash]=($occurrences[$contentIdHash]??0)+1;
            $register=$this->registerAttachment($entry,$id.'|'.$occurrences[$contentIdHash]);
            $entry['EntryId']=$register['entryId'];
            $entry['Params']['Email']['Attachment counter']=$register['counter'];
            $entry['Name']=$nameBase.'|'.$contentIdHash.') #'.$register['counter'].' ['.$attachment->contentType().']';
            $entry['Name']=str_replace('{Missing subject}',$entry['fileName'],$entry['Name']);
            $entry['Params']['File']['MIME-Type']=$attachment->contentType();
            $this->oc['SourcePot\Datapool\Foundation\Filespace']->fileContent2entry($entry);
            $context['messageEntries']++;
        }
        return $context;
    }

    /**
    * Provides the EntryId and counter of an attachment. The counter starts with 1 for the first attachment with the same file name within the same Group and Folder.
    * Emails are read repeatedly, the register ensures that the same attachment of the same email always gets the same EntryId and counter.
    */
    private function registerAttachment(array $entry,string $attachmentId):array
    {
        $location=[$entry['Source']??'',$entry['Group']??'',$entry['Folder']??'',$entry['fileName']];
        $contentHash=hash('sha256',strval($entry['fileContent']));
        $nameKey=hash('sha256',json_encode($location,JSON_INVALID_UTF8_SUBSTITUTE));
        $key=hash('sha256',$nameKey.'|'.$attachmentId.'|'.$contentHash);
        $register=['Class'=>__CLASS__,'EntryId'=>'attachmentRegister'];
        $register=$this->oc['SourcePot\Datapool\Foundation\Filespace']->entryById($register,TRUE)?:$register;
        $ids=$register['Content']['ids']??[];
        if (isset($ids[$key])){
            return $ids[$key];
        }
        $names=$register['Content']['names']??[];
        // remove outdated items
        $ids=array_filter($ids,function(array $item):bool{return $item['time']>time()-self::ATTACHMENT_REGISTER_LIFETIME;});
        $names=array_filter($names,function(array $item):bool{return $item['time']>time()-self::ATTACHMENT_NAME_LIFETIME;});
        // inbox: the first email keeps the content based EntryId, i.e. it is recognised if it was forwarded already
        $isFirst=($entry['Source']??'')===$this->getEntryTable() && !in_array($contentHash,array_column($ids,'entryId'),TRUE);
        $names[$nameKey]=['last'=>intval($names[$nameKey]['last']??0)+1,'time'=>time()];
        $ids[$key]=['entryId'=>$isFirst?$contentHash:$key,'counter'=>$names[$nameKey]['last'],'time'=>time()];
        $register['Content']=['ids'=>$ids,'names'=>$names];
        $this->oc['SourcePot\Datapool\Foundation\Filespace']->updateEntry($register,TRUE,FALSE,FALSE);
        return $ids[$key];
    }

    private function header2entry(array $entry, string $headerStr):array
    {
        $entry['Params']['Email']=[];
        $headerStr=preg_replace('/\r\n([A-Za-z])/','__SPLIT__$1',$headerStr);
        $headerChunks=explode('__SPLIT__',$headerStr);
        foreach($headerChunks as $headerChunk){
            $keyValueDivPos=strpos($headerChunk,': ');
            if ($keyValueDivPos===FALSE){continue;}
            $key=strtolower(substr($headerChunk,0,$keyValueDivPos));
            $value=substr($headerChunk,$keyValueDivPos+2);
            $value=preg_replace('/\r\n\s+/','',$value);
            $values=explode(';',$value);
            foreach($values as $value){
                $value=mb_decode_mimeheader($value);
                // get sub arrays
                preg_match('/([a-zA-Z]+)\=([^?].*)/',$value,$match);
                $subKey=$match[1]??'root';
                $value=$match[2]??$value;
                $entry['Params']['Email'][$key][$subKey]=$value;
                if (strtolower($key)==='message-id' && stripos($subKey,'root')!==FALSE){
                    $entry['message-id']=$value;
                }
            }            
        }
        // add date
        $entry['Date']=$this->getEmailDate([$entry['Params']['Email']['date']['root']??'',$entry['Params']['Email']['received']['root']??'']);
        return $entry;
    }

    /**
    * @return string The first valid date or the current date, the header is set by the sender and might contain an invalid date
    */
    private function getEmailDate(array $dates):string
    {
        foreach($dates as $date){
            // remove a trailing comment, e.g. "(CET)"
            $date=trim(preg_replace('/\s*\([^()]*\)\s*$/','',strval($date)));
            if ($date===''){continue;}
            try{
                return $this->oc['SourcePot\Datapool\Tools\MiscTools']->getDateTime($date,'',\SourcePot\Datapool\Root::DB_TIMEZONE);
            } catch(\Exception $e){
                continue;
            }
        }
        return $this->oc['SourcePot\Datapool\Tools\MiscTools']->getDateTime('now');
    }

    /******************************************************************************************************************************************
    * TRANSMITTER: Email transmitter 
    */
    public function send(string $recipient,array $entry):int
    {
        $sentEntriesCount=0;
        $userEntryTable=$this->oc['SourcePot\Datapool\Foundation\User']->getEntryTable();
        // get recipient user entry 
        $recipient=$this->oc['SourcePot\Datapool\Foundation\Database']->entryById(['Source'=>$userEntryTable,'EntryId'=>$recipient],TRUE);
        $flatRecipient=$this->oc['SourcePot\Datapool\Tools\MiscTools']->arr2flat($recipient);
        // get sender user entry 
        $sender=$this->oc['SourcePot\Datapool\Foundation\Database']->entryById(['Source'=>$userEntryTable,'EntryId'=>$this->oc['SourcePot\Datapool\Root']->getCurrentUserEntryId()],TRUE);
        $flatSender=$this->oc['SourcePot\Datapool\Tools\MiscTools']->arr2flat($sender);
        //
        $flatUserContentKey=$this->getRelevantFlatUserContentKey();
        if (empty($flatRecipient[$flatUserContentKey])){
            $this->oc['logger']->log('notice','Failed to send email: recipient email address is empty',[]);    
        } else {
            $smtpSettings=$this->getTransmitterSetting(__CLASS__)['Content'];
            if (empty($smtpSettings['Enabled'])){
                $this->oc['logger']->log('notice','Failed to send email: SMTP transmitter is disabled',[]);    
                return $sentEntriesCount;
            }
            $entry['Content']['Subject']=$entry['Content']['Subject']??$entry['Name']??'Entry Name missing...';
            $entry['Content']['To']=$flatRecipient[$flatUserContentKey];
            $entry['Content']['ToName']=$this->oc['SourcePot\Datapool\Foundation\User']->userAbstract($recipient,1);
            if (empty($flatSender[$flatUserContentKey])){
                $entry['Content']['From']=$this->oc['SourcePot\Datapool\Foundation\Backbone']->getSettings('emailWebmaster');
                $entry['Content']['FromName']=$smtpSettings['Originator'];
            } else {
                $entry['Content']['From']=$flatSender[$flatUserContentKey];
                $entry['Content']['FromName']=$this->oc['SourcePot\Datapool\Foundation\User']->userAbstract($sender,1);
            }
            $file=$this->oc['SourcePot\Datapool\Foundation\Filespace']->selector2file($entry);
            if (is_file($file)){
                $fileContent=file_get_contents($file);
                $entry['file']=($this->oc['SourcePot\Datapool\Foundation\Filespace']->getPrivatTmpDir()).$entry['Params']['File']['Name'];
                file_put_contents($entry['file'],$fileContent);
            }
            // send entry
            $mail = new PHPMailer();
            $mail->isSMTP();
            //Enable SMTP debugging
            $mail->SMTPDebug=SMTP::DEBUG_OFF;       // for production use
            //$mail->SMTPDebug=SMTP::DEBUG_CLIENT;   // client messages;
            //$mail->SMTPDebug=SMTP::DEBUG_SERVER;   // client and server messages;
            
            //Set the hostname of the mail server
            $mail->Host=$smtpSettings['SMTP server'];
            //Use `$mail->Host = gethostbyname('smtp.gmail.com');`
            //if your network does not support SMTP over IPv6,
            //though this may cause issues with TLS

            //Set the SMTP port number:
            // - 465 for SMTP with implicit TLS, a.k.a. RFC8314 SMTPS or
            // - 587 for SMTP+STARTTLS
            $mail->Port=$smtpSettings['Port'];

            //Set the encryption mechanism to use:
            if ($smtpSettings['Port']==465){
                // - SMTPS (implicit TLS on port 465) or
                $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
            } else if ($smtpSettings['Port']==587){
                // - STARTTLS (explicit TLS on port 587)
                $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
            } else {

            }
            // authentication
            $authenticationMethod=$smtpSettings['Authentication method']??'normal_password';
            if ($authenticationMethod==='no_authentication'){
                $mail->SMTPAuth=FALSE;
            } else {
                $mail->SMTPAuth=TRUE;
                $mail->Username=$smtpSettings['User']??'';
                $mail->Password=$smtpSettings['Password']??'';
                if ($authenticationMethod==='encrypted_password'){
                    $mail->AuthType='CRAM-MD5';
                } else if ($authenticationMethod!=='normal_password'){
                    // PHPMailer does not support Kerberos/GSSAPI or NTLM
                    $this->oc['logger']->log('notice','Email authentication method "{method}" is not supported, the method is selected automatically.',['method'=>$authenticationMethod]);
                }
            }
            // create header and body
            $mail->CharSet='UTF-8';
            $from=($smtpSettings['From']??'')?:($entry['Content']['From']??'')?:($smtpSettings['User']??'');
            $mail->setFrom($from,$entry['Content']['FromName']??'');
            //$mail->addReplyTo('replyto@example.com', 'First Last');
            $mail->addAddress($entry['Content']['To'],$entry['Content']['ToName']??'');
            $mail->Subject=$entry['Content']['Subject'];
            $html=$text='';
            $flatContent=$this->oc['SourcePot\Datapool\Tools\MiscTools']->arr2flat($entry['Content']);
            $skipSections=['From'=>TRUE,'FromName'=>TRUE,'To'=>TRUE,'ToName'=>TRUE,'Subject'=>TRUE,];
            $hideSectionsName=['Message'=>TRUE];
            foreach($flatContent as $section=>$content){
                if ($skipSections[$section]??FALSE){continue;}
                if (empty($hideSectionsName[$section])){
                    $section=$this->oc['SourcePot\Datapool\Tools\MiscTools']->flatKey2label($section);
                    $text.=htmlspecialchars_decode($section)."\r\n";
                    $html.='<h1>'.$section.'</h1>';
                }
                $text.=$this->oc['SourcePot\Datapool\Tools\MiscTools']->stripTags(strval($content))."\r\n\r\n";
                $html.='<div class="content">'.$content.'</div>';
            }
            $html=str_replace('{{html}}',$html,self::HTML_TEMPLATE);
            $html=str_replace('{{title}}','',$html);
            $mail->msgHTML($html);
            $mail->AltBody=$text;
            // add attachment
            if (isset($entry['file'])){
                $mail->addAttachment($entry['file']);
            }
            if ($mail->send()){
                $sentEntriesCount++;
                $this->oc['logger']->log('info','Message "{Subject}" sent to "{To}"',['Subject'=>$entry['Content']['Subject'],'To'=>$entry['Content']['To']]); // never log the message body, it may contain a PIN or password 
            } else {
                $context=['Subject'=>$entry['Content']['Subject'],'To'=>$entry['Content']['To'],'User'=>$smtpSettings['User']??'','From'=>$from,'Error'=>$mail->ErrorInfo];
                $this->oc['logger']->log('notice','Failed to send message "{Subject}" to "{To}" via account "{User}" from "{From}": {Error}',$context); 
            }
        }
        return $sentEntriesCount;
    }
    
    public function transmitterPluginHtml(array $arr):string
    {
        $html='';
        $availableRecipients=$this->oc['SourcePot\Datapool\Foundation\User']->getUserOptions([],$this->getRelevantFlatUserContentKey());
        if ($this->oc['SourcePot\Datapool\Foundation\Access']->isContentAdmin()){
            $settingsHtml=$this->getTransmitterSettingsWidgetHtml(['callingClass'=>__CLASS__]);
            $html.=$this->oc['SourcePot\Datapool\Tools\HTMLbuilder']->app(['icon'=>'Email Settings','html'=>$settingsHtml]);
        }
        // Send message
        $entry=['recipient'=>$this->oc['SourcePot\Datapool\Root']->getCurrentUserEntryId(),'Source'=>$this->getEntryTable(),'Group'=>'Test','Folder'=>'Test','Name'=>'Testmail','Content'=>['Subject'=>'Testmail','Message'=>'Ich bin ein Test']];
        $formData=$this->oc['SourcePot\Datapool\Foundation\Element']->formProcessing(__CLASS__,__FUNCTION__);
        if (isset($formData['cmd']['send'])){
            $entry=array_replace_recursive($entry,$formData['val']);
            if (isset($availableRecipients[$formData['val']['recipient']])){
                $this->send($formData['val']['recipient'],$entry);
            }
        }
        $selectArr=['callingClass'=>__CLASS__,'callingFunction'=>__FUNCTION__,'options'=>$availableRecipients,'key'=>['recipient'],'selected'=>$entry['recipient']];
        $emailMatrix=[];
        $emailMatrix['Recepient']['Value']=$this->oc['SourcePot\Datapool\Tools\HTMLbuilder']->select($selectArr);
        $emailMatrix['Subject']['Value']=$this->oc['SourcePot\Datapool\Foundation\Element']->element(['tag'=>'input','type'=>'text','value'=>$entry['Content']['Subject'],'key'=>['Content','Subject'],'callingClass'=>__CLASS__,'callingFunction'=>__FUNCTION__]);
        $emailMatrix['Message']['Value']=$this->oc['SourcePot\Datapool\Foundation\Element']->element(['tag'=>'textarea','element-content'=>$entry['Content']['Message'],'key'=>['Content','Message'],'callingClass'=>__CLASS__,'callingFunction'=>__FUNCTION__]);
        $emailMatrix['']['Value']=$this->oc['SourcePot\Datapool\Foundation\Element']->element(['tag'=>'button','type'=>'submit','element-content'=>'Send','key'=>['send'],'callingClass'=>__CLASS__,'callingFunction'=>__FUNCTION__]);
        $emailHtml=$this->oc['SourcePot\Datapool\Tools\HTMLbuilder']->table(['matrix'=>$emailMatrix,'caption'=>'Email test','keep-element-content'=>TRUE,'hideHeader'=>TRUE]);
        $html.=$this->oc['SourcePot\Datapool\Tools\HTMLbuilder']->app(['icon'=>'Create Email','html'=>$emailHtml]);
        return $html;
    }
    
    public function getRelevantFlatUserContentKey():string
    {
        $flatUserContentKey='Content'.(\SourcePot\Datapool\Root::ONEDIMSEPARATOR).'Contact details'.(\SourcePot\Datapool\Root::ONEDIMSEPARATOR).'Email';
        return $flatUserContentKey;
    }

    private function getTransmitterSetting($callingClass){
        $EntryId=preg_replace('/\W/','_',$callingClass);
        $setting=['Class'=>'!'.__CLASS__.'-tec','EntryId'=>$EntryId];
        $setting['Content']=[];
        $settings=$this->oc['SourcePot\Datapool\Foundation\Filespace']->entryByIdCreateIfMissing($setting,TRUE);
        $settings['Content']['Port']=intval($settings['Content']['Port']??465);
        return $settings;
    }

    private function getTransmitterSettingsWidgetHtml($arr):string
    {
        $setting=$this->getTransmitterSetting($arr['callingClass']);
        $html=$this->oc['SourcePot\Datapool\Foundation\Definitions']->entry2form($setting,FALSE);
        return $html;
    }
    /******************************************************************************************************************************************
    * HomeApp Interface Implementation
    * 
    */
    
    public function contactForm(array $arr):array
    {
        // get settings
        $currentUser=$this->oc['SourcePot\Datapool\Root']->getCurrentUser();
        $flatCurrentUser=$this->oc['SourcePot\Datapool\Tools\MiscTools']->arr2flat($currentUser);
        $template=$this->oc['SourcePot\Datapool\Tools\MiscTools']->addEntryId($arr['selector'],['Source','Group','Folder','Name'],'0','',FALSE);
        $template=$this->oc['SourcePot\Datapool\Foundation\Database']->entryByIdCreateIfMissing($template,TRUE);
        // process form
        $formData=$this->oc['SourcePot\Datapool\Foundation\Element']->formProcessing($arr['callingClass'],$arr['callingFunction']);
        $values=$formData['val'];
        if (isset($formData['cmd']['send']) && empty($this->isInvalidForm($formData['val'])) && $this->contactFormLimitReached()){
            $arr['html']=$this->oc['SourcePot\Datapool\Tools\HTMLbuilder']->element(['tag'=>'p','element-content'=>self::CONTACT_FORM['Rate_limit'],'class'=>'contact-form']);
            $this->oc['logger']->log('notice','Contact form message not sent, limit of messages per hour reached.',[]);
            return $arr;
        } else if (isset($formData['cmd']['send']) && empty($this->isInvalidForm($formData['val']))){
            $pageTitle=$this->oc['SourcePot\Datapool\Foundation\Backbone']->getSettings('pageTitle');
            $email=htmlentities(mb_substr($formData['val']['Email'],0,255));
            $phone=htmlentities(mb_substr($formData['val']['Phone']??'',0,30));
            $sentBy=$this->oc['SourcePot\Datapool\Foundation\User']->userAbstract($currentUser,4);
            $message=htmlentities(mb_substr($formData['val']['Message'],0,1000));
            $message=str_replace("\n",'<br/>',$message);
            $content=[
                'Subject'=>htmlentities($pageTitle).': '.$this->getSubjectOptions($template['Content']??[],intval($formData['val']['Subject']??0)),
                'Message'=>$message,
                'Provided email'=>$email,
                'Provided phone number'=>$phone,
                'Sent by'=>$sentBy,
            ];
            $this->contactFormCountMessage();
            $sentCount=$this->send($template['Content']['To'],['Content'=>$content]);
            if ($sentCount>0){
                $this->oc['logger']->log('info','Message sent by "{Email}" via contact form.',$formData['val']);
                $sentMatix=$this->oc['SourcePot\Datapool\Tools\MiscTools']->arr2matrix($content);
                $arr['html']=$this->oc['SourcePot\Datapool\Tools\HTMLbuilder']->table(['matrix'=>$sentMatix,'caption'=>self::CONTACT_FORM['Sent'],'hideKeys'=>TRUE,'hideHeader'=>TRUE,'keep-element-content'=>TRUE,'class'=>'contact-form']);
            } else {
                $this->oc['logger']->log('notice','Message by "{Email}" via contact form could not be sent.',$formData['val']);
                $arr['html']=$this->oc['SourcePot\Datapool\Tools\HTMLbuilder']->element(['tag'=>'p','element-content'=>self::CONTACT_FORM['Failed'],'class'=>'contact-form']);
            }
            $refreshBtn=['tag'=>'input','type'=>'submit','value'=>'OK','class'=>'contact-form','callingClass'=>$arr['callingClass'],'callingFunction'=>$arr['callingFunction'],'key'=>['refresh']];
            $arr['html'].=$this->oc['SourcePot\Datapool\Tools\HTMLbuilder']->element($refreshBtn);
            return $arr;
        } else if (isset($formData['cmd']['check'])){
            //
        } else if (isset($formData['cmd']['save']) && $this->oc['SourcePot\Datapool\Foundation\Access']->isContentAdmin()){
            $template['Content']=$formData['val'];
            $template=$this->oc['SourcePot\Datapool\Foundation\Database']->updateEntry($template,TRUE);
        }
        // compile html
        $arr['html']=$arr['html']??'';
        if ($this->oc['SourcePot\Datapool\Foundation\Access']->isContentAdmin()){
            $availableRecipients=$this->oc['SourcePot\Datapool\Foundation\User']->getUserOptions([],$this->getRelevantFlatUserContentKey());
            $toEl=['options'=>$availableRecipients,'selected'=>$template['Content']['To'],'key'=>['To'],'class'=>'contact-form','callingClass'=>$arr['callingClass'],'callingFunction'=>$arr['callingFunction'],'excontainer'=>TRUE];
            $arr['html'].=$this->oc['SourcePot\Datapool\Tools\HTMLbuilder']->element(['tag'=>'h2','element-content'=>self::CONTACT_FORM['Recipient'],'keep-element-content'=>TRUE]);
            $arr['html'].=$this->oc['SourcePot\Datapool\Tools\HTMLbuilder']->select($toEl);
            $arr['html'].=$this->oc['SourcePot\Datapool\Tools\HTMLbuilder']->element(['tag'=>'h2','element-content'=>self::CONTACT_FORM['Subject'],'keep-element-content'=>TRUE]);
            $subjectOptionsEl=['tag'=>'textarea','minlength'=>10,'element-content'=>$template['Content']['subjectOptions']??"Option 1\nOption 2\nOption 3\nOption 4\n",'placeholder'=>'Option 1<br/>Option 2<br/>Option 3<br/>','class'=>'contact-form','callingClass'=>$arr['callingClass'],'callingFunction'=>$arr['callingFunction'],'key'=>['subjectOptions'],'excontainer'=>TRUE];
            $arr['html'].=$this->oc['SourcePot\Datapool\Tools\HTMLbuilder']->element($subjectOptionsEl);
            $saveBtn=['tag'=>'input','type'=>'submit','value'=>'Save','class'=>'contact-form','callingClass'=>$arr['callingClass'],'callingFunction'=>$arr['callingFunction'],'key'=>['save']];
            $arr['html'].=$this->oc['SourcePot\Datapool\Tools\HTMLbuilder']->element($saveBtn);
        }
        if (empty($template['Content']['To'])){
            $arr['html'].=$this->oc['SourcePot\Datapool\Tools\HTMLbuilder']->element(['tag'=>'p','element-content'=>self::CONTACT_FORM['Recipient_missing'],'keep-element-content'=>TRUE]);;
            return $arr;
        }
        $arr['html'].=$this->oc['SourcePot\Datapool\Tools\HTMLbuilder']->element(['tag'=>'h2','element-content'=>'Subject','keep-element-content'=>TRUE]);
        $subjectEl=['options'=>$this->getSubjectOptions($template['Content']??[],FALSE),'selected'=>intval($values['Subject']??0),'key'=>['Subject'],'class'=>'contact-form','callingClass'=>$arr['callingClass'],'callingFunction'=>$arr['callingFunction'],'excontainer'=>TRUE];
        $arr['html'].=$this->oc['SourcePot\Datapool\Tools\HTMLbuilder']->select($subjectEl);
        $arr['html'].=$this->oc['SourcePot\Datapool\Tools\HTMLbuilder']->element(['tag'=>'h2','element-content'=>self::CONTACT_FORM['Message'],'keep-element-content'=>TRUE]);
        $messageEl=['tag'=>'textarea','minlength'=>10,'element-content'=>$values['Message']??'','placeholder'=>self::CONTACT_FORM['Message_placeholder'],'class'=>'contact-form','callingClass'=>$arr['callingClass'],'callingFunction'=>$arr['callingFunction'],'key'=>['Message'],'excontainer'=>TRUE];
        $arr['html'].=$this->oc['SourcePot\Datapool\Tools\HTMLbuilder']->element($messageEl);
        $arr['html'].=$this->oc['SourcePot\Datapool\Tools\HTMLbuilder']->element(['tag'=>'h2','element-content'=>self::CONTACT_FORM['From'],'keep-element-content'=>TRUE]);
        $currentUserEmail=($values['Email']??'')?:$flatCurrentUser['Content'.(\SourcePot\Datapool\Root::ONEDIMSEPARATOR).'Contact details'.(\SourcePot\Datapool\Root::ONEDIMSEPARATOR).'Email']??'';
        $emailEl=['tag'=>'input','type'=>'email','minlength'=>6,'value'=>$currentUserEmail,'class'=>'contact-form','callingClass'=>$arr['callingClass'],'callingFunction'=>$arr['callingFunction'],'key'=>['Email'],'excontainer'=>TRUE];
        $arr['html'].=$this->oc['SourcePot\Datapool\Tools\HTMLbuilder']->element($emailEl);
        $arr['html'].=$this->oc['SourcePot\Datapool\Tools\HTMLbuilder']->element(['tag'=>'h2','element-content'=>self::CONTACT_FORM['Phone'],'keep-element-content'=>TRUE]);
        $currentUserPhone=($values['Phone']??'')?:$flatCurrentUser['Content'.(\SourcePot\Datapool\Root::ONEDIMSEPARATOR).'Contact details'.(\SourcePot\Datapool\Root::ONEDIMSEPARATOR).'Phone']??'';
        $phoneEl=['tag'=>'input','type'=>'tel','value'=>$currentUserPhone,'placeholder'=>self::CONTACT_FORM['Phone_placeholder'],'class'=>'contact-form','callingClass'=>$arr['callingClass'],'callingFunction'=>$arr['callingFunction'],'key'=>['Phone'],'excontainer'=>TRUE];
        $arr['html'].=$this->oc['SourcePot\Datapool\Tools\HTMLbuilder']->element($phoneEl);
        // button div
        $problemStr=$this->isInvalidForm($values);
        $checkEL=['tag'=>'p','element-content'=>$problemStr,'class'=>'contact-form'];
        $btnDivHtml=$this->oc['SourcePot\Datapool\Tools\HTMLbuilder']->element($checkEL);
        if (empty($problemStr)){
            $btnEL=['tag'=>'input','type'=>'submit','value'=>'Send','class'=>'contact-form','callingClass'=>$arr['callingClass'],'callingFunction'=>$arr['callingFunction'],'key'=>['send'],'style'=>['background-color'=>'var(--greenH)','color'=>'var(--bgColor)']];
        } else {
            $btnEL=['tag'=>'input','type'=>'submit','value'=>'Check','class'=>'contact-form','callingClass'=>$arr['callingClass'],'callingFunction'=>$arr['callingFunction'],'key'=>['check']];
        }
        $btnDivHtml.=$this->oc['SourcePot\Datapool\Tools\HTMLbuilder']->element($btnEL);
        $arr['html'].=$this->oc['SourcePot\Datapool\Tools\HTMLbuilder']->element(['tag'=>'div','element-content'=>$btnDivHtml,'keep-element-content'=>TRUE,'class'=>'contact-form']);
        return $arr;
    }

    private function isInvalidForm($values):string
    {
        $isInvalid=[];
        if (mb_strlen($values['Message']??'')<10){
            $isInvalid[]=$this->oc['SourcePot\Datapool\Foundation\Dictionary']->lng('Message is too short');
        }
        $atSignPos=intval(strpos($values['Email']??'','@'));
        $dotPos=intval(strrpos($values['Email']??'','.'));
        if ($atSignPos<1 || $atSignPos>$dotPos-2 || mb_strlen($values['Email'])<$dotPos+3){
            $isInvalid[]=$this->oc['SourcePot\Datapool\Foundation\Dictionary']->lng('Please provide a valid email address');
        }
        return implode("\n",$isInvalid);
    }

    /**
    * @return array|string All subject options (translated) or, if $getThisOption is an index, the selected option (untranslated).
    * Empty lines are skipped, so the index matches the options of the select element.
    */
    private function getSubjectOptions(array $values,int|bool $getThisOption=FALSE):array|string
    {
        $subjectOptions=[];
        foreach(preg_split('/\R/',strval($values['subjectOptions']??'')) as $subjectOption){
            $subjectOption=trim($subjectOption);
            if ($subjectOption!==''){
                $subjectOptions[]=$subjectOption;
            }
        }
        if (empty($subjectOptions)){
            $subjectOptions=['Miscellaneous'];
        }
        if ($getThisOption!==FALSE){
            return $subjectOptions[$getThisOption]??$subjectOptions[0];
        }
        $options=[];
        foreach($subjectOptions as $subjectOption){
            $options[]=$this->oc['SourcePot\Datapool\Foundation\Dictionary']->lng($subjectOption);
        }
        return $options;
    }

    /**
    * @return bool TRUE if the contact form limit (messages per hour from this IP address or in total) is reached.
    */
    private function contactFormLimitReached():bool
    {
        $counts=$this->contactFormRate(FALSE);
        $ip=$this->oc['SourcePot\Datapool\Root']->getIP(TRUE);
        return count($counts['all'])>=self::CONTACT_FORM_LIMIT_TOTAL || count($counts['ip'][$ip]??[])>=self::CONTACT_FORM_LIMIT_PER_IP;
    }

    private function contactFormCountMessage():void
    {
        $this->contactFormRate(TRUE);
    }

    /**
    * Reads and, if $addMessage is TRUE, updates the timestamps of contact form messages within the last hour.
    */
    private function contactFormRate(bool $addMessage):array
    {
        $counts=['all'=>[],'ip'=>[]];
        $handle=fopen($GLOBALS['dirs']['setup'].self::CONTACT_FORM_RATE_FILE,'c+');
        if ($handle===FALSE){return $counts;}
        flock($handle,LOCK_EX);
        $stored=json_decode(stream_get_contents($handle)?:'',TRUE);
        $oldest=time()-3600;
        $counts['all']=array_values(array_filter($stored['all']??[],fn($t)=>is_int($t) && $t>$oldest));
        foreach(($stored['ip']??[]) as $ip=>$timestamps){
            $timestamps=array_values(array_filter((array)$timestamps,fn($t)=>is_int($t) && $t>$oldest));
            if (!empty($timestamps)){$counts['ip'][$ip]=$timestamps;}
        }
        if ($addMessage){
            $ip=$this->oc['SourcePot\Datapool\Root']->getIP(TRUE);
            $counts['all'][]=time();
            $counts['ip'][$ip][]=time();
        }
        ftruncate($handle,0);
        rewind($handle);
        fwrite($handle,json_encode($counts));
        fflush($handle);
        flock($handle,LOCK_UN);
        fclose($handle);
        return $counts;
    }

    public function getHomeAppWidget(string $name):array
    {
        $element=['element-content'=>'','style'=>[]];
        // contact form
        $selector=['Source'=>$this->getEntryTable(),'Group'=>'Forms','Name'=>__FUNCTION__,'Owner'=>'SYSTEM','disableAutoRefresh'=>TRUE];
        $element['element-content'].=$this->oc['SourcePot\Datapool\Tools\HTMLbuilder']->element(['tag'=>'h1','element-content'=>self::CONTACT_FORM['Welcome'],'keep-element-content'=>TRUE]);
        $element['element-content'].=$this->oc['SourcePot\Datapool\Foundation\Container']->container('Web contact form '.__FUNCTION__,'generic',$selector,['method'=>'contactForm','classWithNamespace'=>__CLASS__,],['style'=>['border'=>'none']]);
        return $element;
    }
    
    public function getHomeAppInfo():string
    {
        $info='This widget provides an email contact form';
        return $info;
    }
}
?>
