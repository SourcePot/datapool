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

class Database implements \SourcePot\Datapool\Interfaces\Job{

    private $oc=[];
    
    private $dbObj=FALSE;
    
    public const TIME_BETWEEN_ACTIONS=[
        'Table optimized'=>['min'=>9000,'max'=>864000],
        'Table refreshed indices'=>['min'=>4000,'max'=>86400],
        'Table deleted expired entries'=>['min'=>0,'max'=>300],
    ];
    public const TABLE_UNLOCK_REQUIRED=['persistency'=>TRUE];
    public const CHARACTER_SET='utf8mb4';
    public const TABLE_COLLATION='utf8mb4_unicode_ci';
    public const MAX_IDLIST_COUNT=2000;

    // Entry column access protection: Privileges needed for update access (0 = Cannot be updated at all)
    private const ENTRY_COLUMN_UPDATE_ACCESS=[
        'Source'=>0,
        'Owner'=>0,
        'Privileges'=>32768,
    ];
    
    private $rootEntryTemplate=[
        'EntryId'=>['type'=>'VARCHAR(1024)','value'=>'{{EntryId}}','Description'=>'This is the unique entry key, e.g. EntryId, User hash, etc.','Write'=>0],
        'Group'=>['type'=>'VARCHAR(1024)','value'=>\SourcePot\Datapool\Root::GUIDEINDICATOR,'Description'=>'First level ordering criterion'],
        'Folder'=>['type'=>'VARCHAR(1024)','value'=>\SourcePot\Datapool\Root::GUIDEINDICATOR,'Description'=>'Second level ordering criterion'],
        'Name'=>['type'=>'VARCHAR(1024)','value'=>\SourcePot\Datapool\Root::GUIDEINDICATOR,'Description'=>'Third level ordering criterion'],
        'Type'=>['type'=>'VARCHAR(240)','value'=>'000000|en|000|{{Source}}','Description'=>'This is the data-type of Content'],
        'Date'=>['type'=>'DATETIME','value'=>'{{nowDateUTC}}','Description'=>'This is the entry date and time'],
        'Content'=>['type'=>'MEDIUMBLOB','value'=>[],'Description'=>'This is the entry Content data'],
        'Params'=>['type'=>'MEDIUMBLOB','value'=>[],'Description'=>'This are the entry Params, e.g. file information of any file attached to the entry, size, name, MIME-type etc.'],
        'Expires'=>['type'=>'DATETIME','value'=>\SourcePot\Datapool\Root::NULL_DATE,'Description'=>'If the current date is later than the Expires-date the entry will be deleted. On insert-entry the init-value is used only if the Owner is not anonymous, set to 10mins otherwise.'],
        'Read'=>['type'=>'SMALLINT UNSIGNED','value'=>'ADMIN_R','Description'=>'This is the entry specific Read access setting. It is a bit-array.'],
        'Write'=>['type'=>'SMALLINT UNSIGNED','value'=>'ADMIN_R','Description'=>'This is the entry specific Write access setting. It is a bit-array.'],
        'Owner'=>['type'=>'VARCHAR(100)','value'=>'{{Owner}}','Description'=>'This is the Owner\'s EntryId or SYSTEM. The Owner has Read and Write access.']
    ];
    
    // is increased by executeStatement() if a statement failed
    private $failedStatementCount=0;

    public function __construct(array $oc)
    {
        $this->oc=$oc;
        $this->resetStatistic();
        // initialize database and get connection
        $this->dbObj=$this->connect();
        $this->collectDatabaseInfo();
        // set default entry access rights
        $accessOptions=$oc['SourcePot\Datapool\Foundation\Access']->getAccessOptions();
        $this->rootEntryTemplate['Read']['value']=$accessOptions['ALL_CONTENTADMIN_R'];
        $this->rootEntryTemplate['Write']['value']=$accessOptions['ALL_CONTENTADMIN_R'];
    }

    public function loadOc(array $oc):void
    {
        $this->oc=$oc;
    }

    public function job(array $vars):array
    {
        // evaluate which action is required
        $toDo=FALSE;
        $allDetectedTables=array_flip(array_keys($GLOBALS['dbInfo']));
        foreach(self::TIME_BETWEEN_ACTIONS as $action=>$timeLimits){
            $newestTimeStamp=$oldestTimeStamp=NULL;
            $allTables=array_merge($allDetectedTables,$vars[$action]??['logger'=>0]);
            foreach($allTables as $table=>$actionTimeStamp){
                if ($newestTimeStamp<$actionTimeStamp || is_null($newestTimeStamp)){
                    $newestTimeStamp=$actionTimeStamp;
                }
                if ($oldestTimeStamp>$actionTimeStamp || is_null($oldestTimeStamp)){
                    $oldestTimeStamp=$actionTimeStamp;
                    if ((time()-$oldestTimeStamp)>$timeLimits['max']){
                        $toDo=['action'=>$action,'table'=>$table];
                    }
                }
            }
            $toDo=((time()-$newestTimeStamp)<$timeLimits['min'])?FALSE:$toDo;
            if (!empty($toDo)){break;}
        }
        // run required action
        if (empty($toDo)){
            $vars['action']='There was nothing to do...';
        } else {
            $startTime=hrtime(TRUE);
            $this->resetStatistic();    
            if ($toDo['action']==='Table optimized'){
                if ($this->isValidTable($toDo['table']) !== FALSE){
                    $sql='OPTIMIZE TABLE `'.$toDo['table'].'`;';
                    $stmt=$this->executeStatement($sql,[]);
                    $vars['OPTIMIZE TABLE'][$toDo['table']]=$stmt->fetchAll(\PDO::FETCH_ASSOC);
                    $this->addTimeConsumptionSignal('Time consumption table optimization [ms]','table optimisation',$toDo['table'],$startTime);
                }
            } else if ($toDo['action']==='Table refreshed indices'){
                $this->dropTableIndices($toDo['table']);
                $this->setTableIndices($toDo['table']);
                $this->addTimeConsumptionSignal('Time consumption refreshing table indices [ms]','refresh of the table indices',$toDo['table'],$startTime);
            } else if ($toDo['action']==='Table deleted expired entries'){
                $toDo['table']='';
                foreach($GLOBALS['dbInfo'] as $table=>$template){
                    $startTime=hrtime(TRUE);
                    $this->resetStatistic();
                    $statistic=$this->deleteExpiredEntries($table);
                    $toDo['table'].=$table.', ';
                    // update deleted signal
                    $params=['yMin'=>0];
                    $params['description']='Each data point represents a deletion event for expired entries in the table. The value stands the amount of deleted entries & the label for the time consumption.';
                    $params['label']=round((hrtime(TRUE)-$startTime)/1000000).' ms';
                    $this->oc['SourcePot\Datapool\Foundation\Signals']->updateSignal(__CLASS__,__FUNCTION__,'Expired entries deleted ['.$table.']',$statistic['deleted'],'int',$params);
                }
                $toDo['table']=trim($toDo['table'],', ');
            }
            // add infos to vars
            $vars[$toDo['action']][$toDo['table']]=time();
            $vars['action']=$toDo['action'].' ['.$toDo['table'].']';
        }
        $vars['html']='<h3>'.$vars['action'].'</h3>';
        $vars['Last run']=time();
        return $vars;
    }

    /**
    * Adds a data point to the time consumption signal of a table maintenance action, the label is the table name.
    */
    private function addTimeConsumptionSignal(string $signalName,string $actionDescription,string $table,int|float $startTime):void
    {
        $params=['yMin'=>0,'label'=>$table];
        $params['description']='Each data point represents a '.$actionDescription.'. The data value represents the time consumption & the label the table name';
        $this->oc['SourcePot\Datapool\Foundation\Signals']->updateSignal(__CLASS__,'job',$signalName,round((hrtime(TRUE)-$startTime)/1000000),'int',$params);
    }

    public function getDbStatus():string|bool
    {
        if (isset($this->dbObj)){
            return $this->dbObj->getAttribute(\PDO::ATTR_CONNECTION_STATUS);
        } else {
            return FALSE;
        }
    }

    public function enrichToReplace(array $toReplace=[]):array
    {
        $toReplace['{{Expires}}']=$this->oc['SourcePot\Datapool\Tools\MiscTools']->getDateTime('now','PT10M');
        $toReplace['{{EntryId}}']=$this->oc['SourcePot\Datapool\Tools\MiscTools']->getEntryId();
        $toReplace['{{Owner}}']=$this->oc['SourcePot\Datapool\Root']->getCurrentUserEntryId();
        return $toReplace;
    }

    public function resetStatistic():array
    {
        $_SESSION[__CLASS__]['Statistic']=['matches'=>0,'updated'=>0,'inserted'=>0,'deleted'=>0,'removed'=>0,'black hole'=>0,'failed'=>0,'skipped'=>0];
        return $_SESSION[__CLASS__]['Statistic'];
    }
    
    public function addStatistic($key,$amount):array
    {
        if (!isset($_SESSION[__CLASS__]['Statistic'])){$this->resetStatistic();}
        $_SESSION[__CLASS__]['Statistic'][$key]+=$amount;
        return $_SESSION[__CLASS__]['Statistic'];
    }
    
    public function getStatistic($key=FALSE):array|int
    {
        if (isset($_SESSION[__CLASS__]['Statistic'][$key])){
            return $_SESSION[__CLASS__]['Statistic'][$key];
        } else {
            return $_SESSION[__CLASS__]['Statistic'];
        }
    }
    
    public function statistic2matrix(array $matrix=[]):array
    {
        if (isset($_SESSION[__CLASS__]['Statistic'])){
            foreach($_SESSION[__CLASS__]['Statistic'] as $key=>$value){
                $matrix[$key]=['Value'=>$value];
            }
        }
        return $matrix;
    }
    
    public function getDbName():string|bool
    {
        if ($this->dbObj){
            $stmt=$this->executeStatement('SELECT DATABASE()');
            $row=$stmt->fetch(\PDO::FETCH_ASSOC);
            return current($row);
        } else {
            return FALSE;
        }
    }

    public function filterTableName(string $table):string
    {
        return preg_replace('/[^a-z]/','',$table);
    }
    
    public function getEntryTemplate(string|bool $table=FALSE):array|bool
    {
        $context=['class'=>__CLASS__,'function'=>__FUNCTION__,'table'=>$table];
        if (empty($table)){
            return $GLOBALS['dbInfo'];
        } else if (isset($GLOBALS['dbInfo'][$table])){
            return $GLOBALS['dbInfo'][$table];
        } else {
            if (isset($this->oc['logger'])){
                $this->oc['logger']->log('warning','Function "{class}→{function}()" called with table="{table}" returned false, table missing.',$context);
            }    
        }
        return FALSE;
    }
    
    public function getEntryTemplateCreateTable(string $table,string $callingClass=''):array
    {
        // If template is registered already, return this template
        if (isset($GLOBALS['dbInfo'][$table]['EntryId']['baseClass'])){
            return $GLOBALS['dbInfo'][$table];
        }
        // Get template
        $entryTemplate=$this->rootEntryTemplate;
        if (method_exists($callingClass,'getEntryTemplate')){
            $entryTemplate['EntryId']['baseClass']=$callingClass;
            $entryTemplate=array_merge($entryTemplate,$this->oc[$callingClass]->getEntryTemplate());                
        }
        // check if database table is missing
        if (!isset($GLOBALS['dbInfo'][$table])){
            // create column definition sql
            $table=$this->filterTableName($table);
            $columnsDefSql='';
            foreach($entryTemplate as $column=>$colTemplate){
                if (!empty($columnsDefSql)){
                    $columnsDefSql.=", ";
                }
                $columnsDefSql.="`".$column."` ".$colTemplate['type'];
            }
            // create table
            $sql="CREATE TABLE `".$table."` (".$columnsDefSql.") DEFAULT CHARSET=".self::CHARACTER_SET." COLLATE ".self::TABLE_COLLATION.";";
            $this->executeStatement($sql,[]);
            if (isset($this->oc['logger'])){
                $this->oc['logger']->log('notice','Created missing database table "{table}"',['table'=>$table,'function'=>__FUNCTION__,'class'=>__CLASS__]);
            }
            // set standard indices
            $this->setTableIndices($table);
        }
        return $GLOBALS['dbInfo'][$table]=$entryTemplate;
    }
    
    public function getTableIndices(string $table):array
    {
        if ($this->isValidTable($table) === FALSE){
            return [];
        }
        return $this->fetchTableIndices($table);
    }

    /**
    * Returns the indices of a table, the table name must have been validated by the caller.
    */
    private function fetchTableIndices(string $table):array
    {
        $indices=[];
        $stmt=$this->executeStatement("SHOW INDEXES FROM `".$table."`;",[]);
        while($row=$stmt->fetch(\PDO::FETCH_ASSOC)){
            $indices[$row["Key_name"]]=$row;
        }
        return $indices;
    }
    
    public function updateCollation(string $table):array|bool
    {
        if ($this->isValidTable($table) === FALSE){
            return FALSE;
        }
        $updateSql=$result=[];
        $stmt=$this->executeStatement("SELECT TABLE_NAME, COLLATION_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE table_name LIKE :table;",[':table'=>$table]);
        while($row=$stmt->fetch(\PDO::FETCH_ASSOC)){
            if ($table!==$row['TABLE_NAME']){
                continue;
            }
            if ($row['COLLATION_NAME']===self::TABLE_COLLATION || $row['COLLATION_NAME']===NULL){continue;}
            $updateSql[]="ALTER TABLE `".$row['TABLE_NAME']."` CHARACTER SET ".self::CHARACTER_SET." COLLATE ".self::TABLE_COLLATION.";";
            $updateSql[]="ALTER TABLE `".$row['TABLE_NAME']."` CONVERT TO CHARACTER SET ".self::CHARACTER_SET." COLLATE ".self::TABLE_COLLATION.";";
            break;
        }
        if (empty($updateSql)){
            $this->oc['logger']->log('info','Table "{table}" CHARACTER_SET and TABLE_COLLATION is already up-to-date',['table'=>$table]);
        } else {
            $this->dropTableIndices($table);
            foreach($updateSql as $sql){
                $stmt=$this->executeStatement($sql,[]);
                $result=$stmt->fetchAll(\PDO::FETCH_ASSOC);
            }
            $this->oc['logger']->log('notice','Updated CHARACTER_SET and TABLE_COLLATION of table "{table}"',['table'=>$table]);
            $this->setTableIndices($table);
        }
        return $result??FALSE;
    }

    public function setTableIndices(string $table):array|bool
    {
        if ($this->isValidTable($table) === FALSE){
            return FALSE;
        }
        $context=['table'=>$table,'class'=>__CLASS__,'function'=>__FUNCTION__];
        // add only missing indices, adding an existing index triggers an SQL error
        $existingIndices=$this->fetchTableIndices($table);
        $updateSql=$result=[];
        if (!isset($existingIndices['STD'])){
            $updateSql['STD']="ALTER TABLE `".$table."` ADD INDEX STD (`EntryId`(30),`Group`(30),`Folder`(30),`Name`(30)); ";
        }
        if (!isset($existingIndices['PRIMARY'])){
            $updateSql['PRIMARY']="ALTER TABLE `".$table."` ADD PRIMARY KEY (`EntryId`(40)); ";
        }
        if (empty($updateSql)){
            return $result;
        }
        foreach($updateSql as $sql){
            $result[]=$this->executeStatement($sql,[]);
        }
        $context['added']=implode(', ',array_keys($updateSql));
        $this->oc['logger']->log('notice','Added indices "{added}" to database table "{table}"',$context);
        return $result;
    }

    public function dropTableIndices(string $table):bool
    {
        if ($this->isValidTable($table) === FALSE){
            return FALSE;
        }
        $context=['table'=>$table,'class'=>__CLASS__,'function'=>__FUNCTION__,'dropped'=>''];
        $indices=$this->fetchTableIndices($table);
        foreach($indices as $keyName=>$indexArr){
            $context['dropped'].=$keyName.' | ';
            $this->executeStatement("ALTER TABLE `".$table."` DROP INDEX `".$keyName."`; ",[]);
        }
        $context['dropped']=trim($context['dropped'],'| ');
        $this->oc['logger']->log('notice','Existing indices "{dropped}" and "primary key" of database table "{table}" dropped.',$context);
        return TRUE;
    }

    public function unifyEntry(array $entry,bool $addDefaults=FALSE):array
    {
        if (empty($entry['Source'])){
            throw new \ErrorException('Method '.__FUNCTION__.' called with empty entry Source.',0,E_ERROR,__FILE__,__LINE__);    
        }
        $entry=$this->addType2entry($entry);
        $classWithNamespace=$this->oc['SourcePot\Datapool\Root']->source2class($entry['Source']);
        if (isset($this->oc[$classWithNamespace])){
            if (method_exists($this->oc[$classWithNamespace],'unifyEntry')){
                $entry=$this->oc[$classWithNamespace]->unifyEntry($entry,$addDefaults);
            }
        }
        if ($addDefaults){
            $entry=$this->addEntryDefaults($entry);
        }
        $entry=$this->oc['SourcePot\Datapool\Tools\FileContent']->enrichEntry($entry);
        $entry=$this->oc['SourcePot\Datapool\Root']->substituteWithPlaceholder($entry);
        return $entry;    
    }

    public function addEntryDefaults(array $entry):array
    {
        $entryTemplate=(isset($GLOBALS['dbInfo'][$entry['Source']]))?$GLOBALS['dbInfo'][$entry['Source']]:$this->rootEntryTemplate;
        foreach($entryTemplate as $column=>$defArr){
            if (!isset($defArr['value'])){continue;}
            if (!isset($entry[$column])){
                $entry[$column]=$defArr['value'];
            } else if ($entry[$column]===FALSE){
                $entry[$column]=$defArr['value'];
            }
        }
        return $entry;
    }
    
    public function addType2entry(array $entry, $lngCode=NULL):array
    {
        // recover existing type
        $typeComps=explode('|',(strval($entry['Type']??'')));
        if (count($typeComps)===4){
            $typeArr=$typeComps;
        } else {
            $typeArr=[];
        }
        // is guide entry?
        if (mb_strpos(strval($entry['EntryId']??''),\SourcePot\Datapool\Root::GUIDEINDICATOR)!==FALSE){
            $typeArr[0]=\SourcePot\Datapool\Root::GUIDEINDICATOR;
        } else {
            $typeArr[0]=str_pad('',strlen(\SourcePot\Datapool\Root::GUIDEINDICATOR),'0');
        }
        // use current language code, if no language code is provided
        $lngCode=$lngCode??$typeArr[1]??$this->oc['SourcePot\Datapool\Foundation\Dictionary']->getLanguageCode();
        $typeArr[1]=(empty(\SourcePot\Datapool\Root::USE_LANGUAGE_IN_TYPE[$entry['Source']]))?('00'):$lngCode;
        // MIME-type of linked file
        if (empty($entry['Params']['File']['MIME-Type'])){
            $typeArr[2]='000';
        } else {
            $mimeComps=explode('/',$entry['Params']['File']['MIME-Type']);
            $typeArr[2]=array_pop($mimeComps);
        }
        // keep original entry Source
        $typeArr[3]=$typeArr[3]??$entry['Source'];
        // finalize Type
        $entry['Type']=implode('|',$typeArr);
        return $entry;
    }

    public function connect(string $class=__CLASS__, string $entryId='connect', bool $exitOnException=TRUE):object|bool
    {
        $dbObj=FALSE;
        $namespaceComps=explode('\\',__NAMESPACE__);
        $dbName=mb_strtolower($namespaceComps[0]);
        $access=['Class'=>$class,'EntryId'=>$entryId,'Read'=>65535];
        $access['Content']=['dbServer'=>'localhost','dbName'=>$dbName,'dbUser'=>'webpage','dbUserPsw'=>'ADD_DATABASE_USER_PASSWORD_HERE'];
        $access=$this->oc['SourcePot\Datapool\Foundation\Filespace']->entryByIdCreateIfMissing($access,TRUE);
        try{
            // only one SQL command per statement, this limits the damage of an SQL injection
            $dbObj=new \PDO('mysql:host='.$access['Content']['dbServer'].';dbname='.$access['Content']['dbName'],$access['Content']['dbUser'],$access['Content']['dbUserPsw'],[\PDO::MYSQL_ATTR_MULTI_STATEMENTS=>FALSE]);
            $dbObj->exec("SET CHARACTER SET '".self::CHARACTER_SET."'");
            $dbObj->exec("SET NAMES ".self::CHARACTER_SET);
        } catch (\Exception $e){
            if ($exitOnException){
                $entryFile=$this->oc['SourcePot\Datapool\Foundation\Filespace']->selector2file($access);
                $msg=$e->getMessage();
                echo $this->oc['SourcePot\Datapool\Root']->getBackupPageContent('<i>The problem is: '.$msg.'</i><br/>Please check the credentials '.$entryFile);
                exit(0);
            } else {
                throw new \Exception($e->getMessage());
            }
        }
        return $dbObj;
    }
    
    private function collectDatabaseInfo():void
    {
        $GLOBALS['dbInfo']=[];
        $sql='SHOW TABLES;';
        $stmt=$this->executeStatement($sql);
        $tables=$stmt->fetchAll(\PDO::FETCH_ASSOC);
        foreach($tables as $table){
            $table=current($table);
            $GLOBALS['dbInfo'][$table]=$this->rootEntryTemplate;
        }
    }

    public function isValidTable(string|NULL|bool $table):bool
    {
        if (empty($table)){
            return FALSE;
        } else if (isset($GLOBALS['dbInfo'][$table])){
            return TRUE;
        } else {
            $this->oc['logger']->log('error','Maybe SQL injection attempt, table="{table}"',['table'=>$table]);
            return FALSE;
        }
    }

    public function executeStatement(string $sql,array $inputs=[],object|bool $dbObj=FALSE):object
    {
        $startTimeStamp=hrtime(TRUE);
        if ($dbObj===FALSE){
            $dbObj=$this->dbObj;
        }
        $stmtArr=$this->bindValues($sql,$inputs,$dbObj);
        try{
            $stmtArr['stmt']->execute();
        } catch (\Exception $e){
            $this->failedStatementCount++;
            $context=$stmtArr;
            $context['error']=$e->getMessage();
            $this->oc['logger']->log('critical','SQL execution for "{sqlSimulated}" triggered error: "{error}".',$context);
        }
        $this->oc['SourcePot\Datapool\Root']->add2profile(__CLASS__,__FUNCTION__,$stmtArr['sqlSimulated'],$startTimeStamp);
        return $stmtArr['stmt'];
    }
    
    private function bindValues(string $sql,array $inputs=[],object $dbObj):array
    {
        $return=['sql'=>$sql,'input'=>$inputs,'stmt'=>$dbObj->prepare($sql),'sqlSimulated'=>$sql];
        foreach($inputs as $bindKey=>$bindValue){
            $simulatedValue="'".$bindValue."'";
            $return['sqlSimulated']=str_replace($bindKey,$simulatedValue,$return['sqlSimulated']);
            $return['stmt']->bindValue($bindKey,$bindValue);
        }
        return $return;
    }
    
    /**
    * Returns TRUE if entries of the table must not be changed: the table is invalid, or it is locked and unlock is not set.
    */
    private function isTableBlocked(string|NULL|bool $table,bool $unlock,string $action):bool
    {
        if ($this->isValidTable($table) === FALSE){
            return TRUE;
        }
        if (!empty(self::TABLE_UNLOCK_REQUIRED[$table]) && !$unlock){
            $this->oc['logger']->log('notice','Tried to {action} entries of locked table "{Source}" without setting entry[unlock]=TRUE',['action'=>$action,'Source'=>$table]);
            return TRUE;
        }
        return FALSE;
    }

    private function containsStringWildCards(string $string='abcd\_fgh\%jkl'):int|bool
    {
        return preg_match('/[^\\\\][%_]{1}/',$string);
    }
    
    private function addSelector2result(array $selector,array $result):array
    {
        $selector['app']=$selector['app']??'';
        $result=array_merge($selector,$result);
        return $result;
    }
    
    /**
    * This function creates a sql-query from a selector.
    * For types VARCHAR and BLOB the mysql keyword LIKE will be used, for all other datatypes math operators will be used.
    * If no operator is provided the '=' operator will be applied. Use '!' operator for 'NOT EQUAL'.
    * The operator needs to be added at the end of the column name within the selector,
    * e.g. column name 'Date>=' means Dates larger than or equal to the value provided in the selctor array will be returned.
    * If the selector-key contains the flat-array-key separator, the first part of the key is used as column, 
    * e.g. 'Date|[]|Start' -> refers to column 'Date'.
    */
    private function selector2sql(array $selector,bool $removeGuideEntries=TRUE, bool $useOR=FALSE):array
    {
        $entryTemplate=$GLOBALS['dbInfo'][$selector['Source']];
        $opAlias=['<'=>'LT','<='=>'LE','=<'=>'LE','>'=>'GT','>='=>'GE','=>'=>'GE','='=>'EQ','!'=>'NOT','!='=>'NOT','=!'=>'NOT'];
        $sqlArr=['sql'=>[],'inputs'=>[]];            
        foreach($selector as $column=>$value){
            if ($value===FALSE || $value==\SourcePot\Datapool\Root::GUIDEINDICATOR){
                continue;
            }
            preg_match('/([^<>=!]+)([<>=!]+)/',$column,$match);
            $operator=$match[2]??'=';
            $placeholder=':'.hash('sha256',$column.$opAlias[$operator[0]]);
            $columns=explode(\SourcePot\Datapool\Root::ONEDIMSEPARATOR,$column);
            $column=trim($columns[0],' <>=!');
            if (!isset($entryTemplate[$column])){
                continue;
            }
            if (is_array($value)){
                $value=$this->oc['SourcePot\Datapool\Tools\MiscTools']->arr2json($value);
            }
            if ((strpos($entryTemplate[$column]['type'],'VARCHAR')!==FALSE || strpos($entryTemplate[$column]['type'],'BLOB')!==FALSE) || $this->containsStringWildCards(strval($value))){
                $column='`'.$column.'`';
                if (empty($value)){
                    if ($operator[0]==='<' || $operator[0]==='>' || $operator[0]==='!'){
                        $value='';
                    } else {
                        continue;
                    }
                } else {
                    $value=addslashes($value);
                }
                $query=match($operator){
                    '=' => $column.' LIKE '.$placeholder,
                    default => $column.' NOT LIKE '.$placeholder
                };    
            } else {
                $column='`'.$column.'`';
                $value=$value?:0;
                $query=match($operator){
                    '<' => $column.'<'.$placeholder,
                    '<=','=<' => $column.'<='.$placeholder,
                    '>' => $column.'>'.$placeholder,
                    '>=','=>' => $column.'>='.$placeholder,
                    '!','!=','=!' => $column.'<>'.$placeholder,
                    default => $column.'='.$placeholder
                };
            }
            $sqlArr['sql'][]=$query;
            $sqlArr['inputs'][$placeholder]=$value;
        }
        if ($useOR){
            $sqlArr['sql']=implode(' OR ',$sqlArr['sql']);
        } else {
            $sqlArr['sql']=implode(' AND ',$sqlArr['sql']);
        }
        if (empty($sqlArr['sql'])){
            $sqlArr['sql']='';
        } else {
            $sqlArr['sql']=' WHERE ('.$sqlArr['sql'].')';
        }
        if ($removeGuideEntries){
            if (empty($sqlArr['sql'])){
                $sqlArr['sql']=" WHERE `Type` NOT LIKE '".\SourcePot\Datapool\Root::GUIDEINDICATOR."%'";
            } else {
                $sqlArr['sql'].=" AND `Type` NOT LIKE '".\SourcePot\Datapool\Root::GUIDEINDICATOR."%'";
            }
        }
        return $sqlArr;        
    }    
    
    private function addRights2sql(array $sqlArr,array $user,bool $isSystemCall=FALSE,string $rightType='Read'):array 
    {
        if ($isSystemCall===TRUE){
            return $sqlArr;
        }
        if (strcmp($rightType,'Read')!==0 && strcmp($rightType,'Write')!==0){
            throw new \ErrorException('Function '.__FUNCTION__.': right type '.$rightType.' unknown.',0,E_ERROR,__FILE__,__LINE__);    
        }
        if (empty($user['Owner'])){$user['Owner']='SYSTEM';}
        $user['Owner']=str_replace('%','\%',$user['Owner']);
        $user['Owner']=str_replace('_','\_',$user['Owner']);
        if (!empty($sqlArr['sql'])){$sqlArr['sql'].=" AND";}
        $sqlArr['sql'].=" (((`".$rightType."` & ".intval($user['Privileges']).")>0) OR (`Owner` LIKE :Owner))";
        $sqlArr['inputs'][':Owner']=$user['Owner'];
        if (strpos($sqlArr['sql'],'WHERE')===FALSE){
            $sqlArr['sql']=' WHERE '.$sqlArr['sql'];
        }
        return $sqlArr;
    }
    
    private function addSuffix2sql(array $sqlArr,array $entryTemplate,string|bool $orderBy='Name',bool $isAsc=TRUE,bool|int|string $limit=FALSE,bool|int|string $offset=FALSE):array
    {
        if (!empty($orderBy) && isset($entryTemplate[$orderBy])){
            $sqlArr['sql'].=' ORDER BY `'.$orderBy.'`';
            if ($isAsc===TRUE){$sqlArr['sql'].=' ASC';} else {$sqlArr['sql'].=' DESC';}
        } else if (is_string($orderBy) && strcasecmp($orderBy,'rand()')===0){
            $sqlArr['sql'].=' ORDER BY rand()';    
        }
        $limit=intval($limit);
        if (!empty($limit)){$sqlArr['sql'].=' LIMIT '.$limit;}
        $offset=intval($offset);
        if (!empty($offset)){$sqlArr['sql'].=' OFFSET '.$offset;}
        return $sqlArr;
    }
    
    private function addColumnValue2result(array $result,string $column,$value,array $entryTemplate):array
    {
        if (!isset($entryTemplate[$column]['value'])){
            $result[$column]=$value;
        } else if (is_array($entryTemplate[$column]['value'])){
            $result[$column]=$this->oc['SourcePot\Datapool\Tools\MiscTools']->json2arr((string)$value);
            if (isset($result[$column]['!serialized!']) && empty($result['unlock'])){
                $result[$column]=unserialize($result[$column]['!serialized!'],['allowed_classes'=>FALSE]);
            }
        } else if (strpos($entryTemplate[$column]['type'],'INT')!==FALSE){
            $result[$column]=intval($value);
        } else if (strpos($entryTemplate[$column]['type'],'FLOAT')!==FALSE || strpos($entryTemplate[$column]['type'],'DOUBLE')!==FALSE){
            $result[$column]=floatval($value);
        } else {
            $result[$column]=$value;
        }
        return $result;    
    }

    /**
    * Converts a database row into an entry: typed column values, enrichment and, if a selector is provided, the selector keys.
    */
    private function row2entry(array $row,array $result,string $table,array|NULL $selector=NULL):array
    {
        foreach($row as $column=>$value){
            $result=$this->addColumnValue2result($result,$column,$value,$GLOBALS['dbInfo'][$table]);
        }
        $result=$this->oc['SourcePot\Datapool\Tools\FileContent']->enrichEntry($result);
        if ($selector!==NULL){
            $result=$this->addSelector2result($selector,$result);
        }
        return $result;
    }

    private function standardSelectQuery(array $selector,bool $isSystemCall=FALSE,string $rightType='Read',string|bool $orderBy=FALSE,bool $isAsc=TRUE,bool|int|string $limit=FALSE,bool|int|string $offset=FALSE,bool $removeGuideEntries=TRUE,bool $useOR=FALSE):array
    {
        $user=$this->oc['SourcePot\Datapool\Root']->getCurrentUser();
        $sqlArr=$this->selector2sql($selector,$removeGuideEntries,$useOR);
        $sqlArr=$this->addRights2sql($sqlArr,$user,$isSystemCall,$rightType);
        $sqlArr=$this->addSuffix2sql($sqlArr,$GLOBALS['dbInfo'][$selector['Source']],$orderBy,$isAsc,$limit,$offset);
        return $sqlArr;
    }
    
    public function getRowCount(array $selector,bool $isSystemCall=FALSE,string $rightType='Read',string|bool $orderBy=FALSE,bool $isAsc=TRUE,bool|int|string $limit=FALSE,bool|int|string $offset=FALSE,bool $removeGuideEntries=TRUE,bool $useOR=FALSE):int
    {
        if ($this->isValidTable($selector['Source']??'') === FALSE){
            return 0;
        }
        $sqlArr=$this->standardSelectQuery($selector,$isSystemCall,$rightType,$orderBy,$isAsc,$limit,$offset,$removeGuideEntries,$useOR);
        $sqlArr['sql']='SELECT COUNT(*) FROM (SELECT `EntryId` FROM `'.$selector['Source'].'`'.$sqlArr['sql'].') AS a;';
        $stmt=$this->executeStatement($sqlArr['sql'],$sqlArr['inputs']);
        $rowCount=current($stmt->fetch()?:[]);
        return intval($rowCount);
    }
    
    public function deleteExpiredEntries(string $table):array
    {
        $selector=['Source'=>$table,'Expires<'=>date('Y-m-d H:i:s'),'unlock'=>TRUE];
        return $this->deleteEntries($selector,TRUE);
    }

    public function getAdmins($returnPrimaryKeyOnly=TRUE){
        $source=$this->oc['SourcePot\Datapool\Foundation\User']->getEntryTable();
        $right=$this->oc['SourcePot\Datapool\Foundation\Access']->accessString2int('ADMIN_R');
        $sql="SELECT ".($returnPrimaryKeyOnly ? 'EntryId' : '*')." FROM `".$source."` WHERE ((`Privileges` & ".$right.")>0);";
        $stmt=$this->executeStatement($sql);
        $entries=[];
        while (($row=$stmt->fetch(\PDO::FETCH_ASSOC))!==FALSE){
            $row=$this->row2entry($row,$row,$source);
            $entries[$row['EntryId']]=$row;
        }
        return $entries;
    }
    
    public function getDistinct(array $selector,string $column,bool $isSystemCall=FALSE,string $rightType='Read',string|bool $orderBy=FALSE,bool $isAsc=TRUE,bool|int|string $limit=FALSE,bool|int|string $offset=FALSE,bool $removeGuideEntries=FALSE,bool $useOR=FALSE):\Generator
    {
        $result=['isFirst'=>TRUE,'rowIndex'=>0,'rowCount'=>0,'hash'=>''];
        $column=trim($column,'!');
        if (strcmp($column,'Source')===0){
            $tableArr=$GLOBALS['dbInfo'];
            if ($isAsc){
                ksort($tableArr);
            } else {
                krsort($tableArr);
            }
            foreach($tableArr as $table=>$tableInfoArr){
                $result['Source']=$table;
                yield $result;
                $result['rowIndex']++;
            }
        } else if ($this->isValidTable($selector['Source']??'') === FALSE){
            // invalid table name, maybe SQL injection attempt?
            return $result;
        } else {
            if (!isset($GLOBALS['dbInfo'][$selector['Source']][$column])){
                return $result;
            }
            $sqlArr=$this->standardSelectQuery($selector,$isSystemCall,$rightType,$column,$isAsc,$limit,$offset,$removeGuideEntries,$useOR);
            $sqlArr['sql']='SELECT DISTINCT '.$selector['Source'].'.'.$column.' FROM `'.$selector['Source'].'`'.$sqlArr['sql'].';';
            $stmt=$this->executeStatement($sqlArr['sql'],$sqlArr['inputs'],FALSE);
            $result=['isFirst'=>TRUE,'rowIndex'=>0,'rowCount'=>$stmt->rowCount(),'Source'=>$selector['Source'],'hash'=>'','unlock'=>$selector['unlock']??FALSE];
            $this->addStatistic('matches',$result['rowCount']);
            while (($row=$stmt->fetch(\PDO::FETCH_ASSOC))!==FALSE){
                $result=$this->row2entry($row,$result,$selector['Source'],$selector);
                yield $result;
                $result['isFirst']=FALSE;
                $result['rowIndex']++;
            }
        }
    }

    private function arr2selectExpr(string $table,array $selectExprArr):string
    {
        if (empty($selectExprArr)){
            return $table.'.*';
        } 
        $selectExprSQL=[];    
        foreach($selectExprArr as $column){
            if (isset($GLOBALS['dbInfo'][$table][$column])){
                $selectExprSQL[]=$table.'.'.$column;
            }
        }
        return implode(',',$selectExprSQL);
    }
    
    public function entryIterator(array $selector,bool $isSystemCall=FALSE,string $rightType='Read',string|bool $orderBy=FALSE,bool $isAsc=TRUE,bool|int|string $limit=FALSE,bool|int|string $offset=FALSE,array $selectExprArr=[],bool $removeGuideEntries=TRUE,bool $useOR=FALSE):\Generator
    {
        if ($this->isValidTable($selector['Source']??'') === FALSE){
            return [];
        }
        $sqlArr=$this->standardSelectQuery($selector,$isSystemCall,$rightType,$orderBy,$isAsc,$limit,$offset,$removeGuideEntries,$useOR);
        $selectExprSQL=$this->arr2selectExpr($selector['Source'],$selectExprArr);
        $sqlArr['sql']='SELECT '.$selectExprSQL.' FROM `'.$selector['Source'].'`'.$sqlArr['sql'];
        $sqlArr['sql'].=';';
        $stmt=$this->executeStatement($sqlArr['sql'],$sqlArr['inputs']);
        $result=['isFirst'=>TRUE,'isLast'=>TRUE,'rowIndex'=>-1,'rowCount'=>$stmt->rowCount(),'now'=>time(),'Source'=>$selector['Source'],'hash'=>'','unlock'=>$selector['unlock']??FALSE];
        $this->addStatistic('matches',$result['rowCount']);
        while (($row=$stmt->fetch(\PDO::FETCH_ASSOC))!==FALSE){
            $result['rowIndex']++;
            if (mb_strpos($row['EntryId'],\SourcePot\Datapool\Root::GUIDEINDICATOR)===FALSE){$result['isSkipRow']=FALSE;} else {$result['isSkipRow']=TRUE;}
            foreach($row as $value){
                $result['hash']=crc32($result['hash'].$value);
            }
            $result['isLast']=($result['rowIndex']+1)===$result['rowCount'];
            $result=$this->row2entry($row,$result,$selector['Source'],$selector);
            yield $result;
            $result['isFirst']=FALSE;
        }
    }
    
    public function entryById(array|bool $selector,bool $isSystemCall=FALSE,string $rightType='Read',bool $returnMetaOnNoMatch=FALSE):array
    {
        $result=[];
        if ($this->isValidTable($selector['Source']??'') === FALSE){
            return $result;
        }
        // get entry
        $user=$this->oc['SourcePot\Datapool\Root']->getCurrentUser();
        if (!empty($selector['EntryId'])){
            $sqlArr=['sql'=>"SELECT * FROM `".$selector['Source']."` WHERE `EntryId`=:EntryId",'inputs'=>[':EntryId'=>$selector['EntryId']]];
            $sqlArr=$this->addRights2sql($sqlArr,$user,$isSystemCall,$rightType);
            $sqlArr['sql'].=';';
            $stmt=$this->executeStatement($sqlArr['sql'],$sqlArr['inputs']);
            $result=['isFirst'=>TRUE,'rowIndex'=>0,'rowCount'=>$stmt->rowCount(),'primaryKey'=>'EntryId','primaryValue'=>$selector['EntryId'],'Source'=>$selector['Source'],'unlock'=>$selector['unlock']??FALSE];
            $this->addStatistic('matches',$result['rowCount']);
            $row=$stmt->fetch(\PDO::FETCH_ASSOC);
            if (is_array($row)){
                $result=$this->row2entry($row,$result,$selector['Source'],$selector);
            } else {
                if (!$returnMetaOnNoMatch){
                    $result=[];
                }
            }
        }
        return $result;
    }
    
    private function selector2idGroups(array $selector,bool $isSystemCall=FALSE,string $rightType='Read',string|bool $orderBy=FALSE,bool $isAsc=TRUE,int|bool|string $limit=FALSE,int|bool|string $offset=FALSE,bool $removeFile=TRUE,bool $useOR=FALSE):array
    {
        $groupIndex=$entryIndex=0;
        $entryIdGroups=[];
        foreach($this->entryIterator($selector,$isSystemCall,$rightType,$orderBy,$isAsc,$limit,$offset,['EntryId'],FALSE,$useOR) as $row){
            if ($entryIndex>self::MAX_IDLIST_COUNT){
                $entryIndex=0;
                $groupIndex++;
            }
            $entryIdGroups[$groupIndex][$entryIndex]=$this->dbObj->quote(strval($row['EntryId']));
            $entryIndex++;
            if ($removeFile){
                $entrySelector=['Source'=>$selector['Source'],'EntryId'=>$row['EntryId']];
                $fileToDelete=$this->oc['SourcePot\Datapool\Foundation\Filespace']->selector2file($entrySelector);
                $this->removeFile($fileToDelete);
            }
        }
        return $entryIdGroups;
    }

    private function ids2IdListSelector(array $ids):string
    {
        return 'WHERE `EntryId` IN('.implode(',',$ids).')';
    }

    public function deleteEntries(array $selector,bool $isSystemCall=FALSE):array
    {
        if ($this->isTableBlocked($selector['Source']??'',!empty($selector['unlock']),'delete')){
            return $this->addStatistic('deleted',0);
        }
        // delete entries in groups
        $rowCount=0;
        $idGroups=$this->selector2idGroups($selector,$isSystemCall,'Write',FALSE,FALSE,FALSE,FALSE,removeFile:TRUE);
        foreach($idGroups as $ids){
            // delete entries by id-list
            $sqlWhereClause=$this->ids2IdListSelector($ids);
            $sql='DELETE FROM `'.$selector['Source'].'` '.$sqlWhereClause.';';
            $stmt=$this->executeStatement($sql,[]);
            $rowCount+=$stmt->rowCount();
        }
        return $this->addStatistic('deleted',$rowCount);
    }
    
    public function removeFile(string $file):bool
    {
        if (is_file($file)){
            $removed=unlink($file);
            $this->addStatistic('removed',intval($removed));
        }
        return $removed??FALSE;
    }

    public function insertEntry(array $entry,bool $addDefaults=TRUE):array
    {
        if ($this->isTableBlocked($entry['Source']??'',!empty($entry['unlock']),'insert')){
            return [];
        }
        // complete entry
        $entryTemplate=$this->getEntryTemplate($entry['Source']);
        $entry=$this->unifyEntry($entry,$addDefaults);
        if (!empty($entry['Owner'])){
            if (strpos($entry['Owner'],'ANONYM_')!==FALSE){
                $entry['Expires']=date('Y-m-d H:i:s',time()+600);
            }
        }
        $columns=$values='';
        $inputs=[];
        foreach ($entry as $column => $value){
            if (!isset($entryTemplate[$column]) || strcmp($column,'Source')===0){continue;}
            $sqlPlaceholder=':'.$column;
            $columns.='`'.$column.'`,';
            $values.=$sqlPlaceholder.',';
            if (is_array($value)){
                $value=$this->oc['SourcePot\Datapool\Tools\MiscTools']->arr2json($value);
            }
            $inputs[$sqlPlaceholder]=strval($value);
        }
        $sql="INSERT INTO `".$entry['Source']."` (".trim($columns,',').") VALUES (".trim($values,',').") ON DUPLICATE KEY UPDATE `EntryId`=:EntryId;";
        $stmt=$this->executeStatement($sql,$inputs);
        $this->addStatistic('inserted',$stmt->rowCount());
        $entry=$this->oc['SourcePot\Datapool\Tools\FileContent']->enrichEntry($entry);
        return $entry;
    }

    public function updateEntries(array $selector,array $entry,bool $isSystemCall=FALSE,string $rightType='Write',string|bool $orderBy=FALSE,bool $isAsc=FALSE,int|string|bool $limit=FALSE,int|string|bool $offset=FALSE,$selectExprArr=[],bool $removeGuideEntries=FALSE,bool $useOR=FALSE):int
    {
        if (empty($entry) || $this->isTableBlocked($selector['Source']??'',!empty($entry['unlock']),'update')){
            return 0;
        }
        // prepare update sql string, set values and add sql where clause
        // column access, e.g. only admins may change the Privileges column, is checked by hasColumnAccessRight()
        $entryTemplate=$this->getEntryTemplate($selector['Source']);
        $inputs=[];
        $valueSql='';
        foreach($entry as $column=>$value){
            if (!isset($entryTemplate[$column]) || $value===FALSE || $this->hasColumnAccessRight($column,$isSystemCall)===FALSE){
                continue;
            }
            $sqlPlaceholder=':'.$column;
            $valueSql.="`".$column."`=".$sqlPlaceholder.",";
            if (is_array($value)){
                $value=$this->oc['SourcePot\Datapool\Tools\MiscTools']->arr2json($value);
            }
            $inputs[$sqlPlaceholder]=strval($value);
        }
        if (empty($valueSql)){
            return 0;
        }
        // get entry list
        $idGroups=$this->selector2idGroups($selector,$isSystemCall,$rightType,$orderBy,$isAsc,$limit,$offset,removeFile:FALSE);
        if (empty($idGroups)){
            return 0;
        }
        foreach($idGroups as $ids){
            $sqlWhereClause=$this->ids2IdListSelector($ids);
            $sql="UPDATE `".$selector['Source']."` SET ".trim($valueSql,',')." ".$sqlWhereClause.";";
            $stmt=$this->executeStatement($sql,$inputs);
            $this->addStatistic('updated',$stmt->rowCount());    
        }
        return $this->getStatistic('updated');
    }

    public function hasColumnAccessRight(string $column, bool $isSystemCall):bool
    {
        $requiredRight=self::ENTRY_COLUMN_UPDATE_ACCESS[$column]??65535;
        if ($requiredRight===0){
            return FALSE;
        } else if ($isSystemCall){
            return TRUE;
        } else {
            $user=$this->oc['SourcePot\Datapool\Root']->getCurrentUser();
            return (intval($user['Privileges']??0) & $requiredRight)>0;
        }
    }
    
    public function updateEntry(array $entry,bool $isSystemCall=FALSE,bool $noUpdateButCreateIfMissing=FALSE,bool $addLog=TRUE):array|bool
    {
        $context=['class'=>__CLASS__,'function'=>__FUNCTION__,'isSystemCall'=>$isSystemCall,'noUpdateButCreateIfMissing'=>$noUpdateButCreateIfMissing,'addLog'=>$addLog];
        // only the Admin has the right to update the Privileges column
        if (!empty($entry['Privileges']) && !$this->oc['SourcePot\Datapool\Foundation\Access']->isAdmin() && !$isSystemCall){
            unset($entry['Privileges']);
        }
        // test for required keys and set selector
        if ($this->isValidTable($entry['Source']) === FALSE){
            return FALSE;
        } else if (empty($entry['EntryId'])){
            return FALSE;
        }
        $selector=['Source'=>$entry['Source'],'EntryId'=>$entry['EntryId']];
        // replace right constants
        $entry=$this->oc['SourcePot\Datapool\Foundation\Access']->replaceRightConstant($entry,'Read');
        $entry=$this->oc['SourcePot\Datapool\Foundation\Access']->replaceRightConstant($entry,'Write');
        $entry=$this->oc['SourcePot\Datapool\Foundation\Access']->replaceRightConstant($entry,'Privileges');
        // get existing entry
        $existingEntry=$this->entryById($selector,TRUE,'Write',TRUE);
        if (empty($existingEntry['rowCount'])){
            // no existing entry found -> insert and return entry
            $currentFile=$this->oc['SourcePot\Datapool\Foundation\Filespace']->selector2file($entry);
            if (!is_file($currentFile)){
                // no valid file attachment. clear related meta data
                if (isset($entry['Params']['File'])){$entry['Params']['File']=NULL;}
            }
            // add log
            if ($addLog){
                $currentUserId=$this->oc['SourcePot\Datapool\Root']->getCurrentUserEntryId();
                $dateTimeArr=$this->oc['SourcePot\Datapool\Calendar\Calendar']->timestamp2date(time(),'UTC');
                $entry['Params']['Log'][__FUNCTION__]['insert']=['userName'=>$this->oc['SourcePot\Datapool\Foundation\User']->userAbstract($currentUserId,1),'userEmail'=>$this->oc['SourcePot\Datapool\Foundation\User']->userAbstract($currentUserId,7),'userId'=>$currentUserId,'timestamp'=>$dateTimeArr['Timestamp'],'System'=>$dateTimeArr['System'],'RFC2822'=>$dateTimeArr['RFC2822']];
            }
            // insert new entry
            $entry=$this->insertEntry($entry,TRUE);
        } else if (empty($noUpdateButCreateIfMissing) && $this->oc['SourcePot\Datapool\Foundation\Access']->access($existingEntry,'Write',[],$isSystemCall)){
            // existing entry -> update
            $isSystemCall=TRUE; // if there is write access to an entry, missing read access must not interfere
            $entry=$this->oc['SourcePot\Datapool\Tools\MiscTools']->mergeArr($existingEntry,$entry);
            // add log
            if ($addLog){
                $currentUserId=$this->oc['SourcePot\Datapool\Root']->getCurrentUserEntryId();
                $dateTimeArr=$this->oc['SourcePot\Datapool\Calendar\Calendar']->timestamp2date(time(),'UTC');
                $entry['Params']['Log'][__FUNCTION__]['update']=['user'=>$this->oc['SourcePot\Datapool\Foundation\User']->userAbstract($currentUserId,1),'userEmail'=>$this->oc['SourcePot\Datapool\Foundation\User']->userAbstract($currentUserId,7),'userId'=>$currentUserId,'timestamp'=>$dateTimeArr['Timestamp'],'System'=>$dateTimeArr['System'],'RFC2822'=>$dateTimeArr['RFC2822']];
            }
            // update entry
            $entry=$this->unifyEntry($entry,TRUE);
            $this->updateEntries($selector,$entry,$isSystemCall,'Write',FALSE,FALSE,FALSE,FALSE,[],FALSE);
            $entry=$this->entryById($selector,$isSystemCall,'Read');
            $context['Info']='Entry updated by "'.__FUNCTION__.'"';
        } else if (!$this->oc['SourcePot\Datapool\Foundation\Access']->access($existingEntry,'Write',[],$isSystemCall)){
            // existing entry -> no write access -> no update 
            $entry=$existingEntry;
            $context['Info']='Entry not updated by "'.__FUNCTION__.'", no write access';
        } else {
            // existing entry -> noUpdateButCreateIfMissing -> no update 
            $entry=$existingEntry;
            $context['Info']='Entry not updated by "'.__FUNCTION__.'", no update of existing entry';
        }
        $entry[__FUNCTION__]=$context;
        return $entry;
    }
    
    public function entryByIdCreateIfMissing(array $entry,bool $isSystemCall=FALSE):array
    {
        $entry[__FUNCTION__]=['class'=>__CLASS__,'function'=>__FUNCTION__,'isSystemCall'=>$isSystemCall];
        if (empty($entry['EntryId'])){
            $entry[__FUNCTION__]['notice']='EntryId empty';
        } else {
            $entry=$this->updateEntry($entry,$isSystemCall,TRUE);
        }
        return $entry;
    }
    
    public function hasEntry(array $selector,bool $isSystemCall=TRUE,string $rightType='Read',bool $removeGuideEntries=TRUE,bool $useOR=FALSE):array|bool
    {
        if ($this->isValidTable($selector['Source']??'') === FALSE){
            return FALSE;
        }
        if (empty($selector['EntryId'])){
            foreach($this->entryIterator($selector,$isSystemCall,$rightType,FALSE,TRUE,2,FALSE,[],$removeGuideEntries,$useOR) as $entry){
                return $entry;
            }
        } else {
            return $this->entryById($selector,$isSystemCall,$rightType);
        }
        return FALSE;
    }
        
    public function moveEntryOverwriteTarget($sourceEntry,$targetSelector,$isSystemCall=TRUE,$isTestRun=FALSE,$keepSource=FALSE,$updateSourceFirst=FALSE):array
    {
        $context=['class'=>__CLASS__,'function'=>__FUNCTION__,'sourceUpdatedFirst'=>FALSE,'sourceTargetEntryIdMatch'=>FALSE,'copyAttachedFile'=>FALSE,'movedAttachedFile'=>FALSE,'attachedFileProcessed'=>FALSE,'noWriteAccess'=>FALSE];
        // test for required keys and set selector
        if (empty($sourceEntry['Source']) || empty($sourceEntry['EntryId']) || empty($targetSelector)){
            $this->oc['logger']->log('error','{class} → {function} called with empty sourceEntry[Source], sourceEntry[EntryId] or targetEntry. Source entry was not moved.',$context);    
            return [];
        }
        if ($this->oc['SourcePot\Datapool\Foundation\Access']->access($sourceEntry,'Write',[],$isSystemCall)){
            // write access
            if ($updateSourceFirst && !$isTestRun){
                $sourceEntry=$this->updateEntry($sourceEntry,$isSystemCall);
                $context['sourceUpdatedFirst']=TRUE;
            }
            // apply target selector to source entry
            $targetEntry=array_replace_recursive($sourceEntry,$targetSelector);
            $targetEntry=$this->oc['SourcePot\Datapool\Tools\MiscTools']->addEntryId($targetEntry,['Source','Group','Folder','Name'],'0','',FALSE);
            if (strcmp($sourceEntry['EntryId'],$targetEntry['EntryId'])===0){
                // source and target EntryId identical, attachment does not need to be touched
                if (!$isTestRun){
                    $targetEntry=$this->updateEntry($targetEntry,$isSystemCall);
                    $context['sourceTargetEntryIdMatch']=TRUE;
                }
            } else {
                // move or copy attached file to target
                $context['fileError']=FALSE;
                $sourceFile=$this->oc['SourcePot\Datapool\Foundation\Filespace']->selector2file($sourceEntry);
                $targetFile=$this->oc['SourcePot\Datapool\Foundation\Filespace']->selector2file($targetEntry);
                $backupFile='';
                if (is_file($sourceFile) && !$isTestRun && empty($targetEntry['__BLACKHOLE__'])){
                    // keep the file of an existing target until the target is saved
                    $hasTargetFile=is_file($targetFile);
                    if ($hasTargetFile && rename($targetFile,$targetFile.'.bak')){
                        $backupFile=$targetFile.'.bak';
                    }
                    if ($hasTargetFile && !$backupFile){
                        $context['fileError']='existing target file is not writable';
                    } else {
                        $context['fileError']=$this->copyFileError($sourceFile,$targetFile);
                        if ($context['fileError']){$this->restoreTargetFile($targetFile,$backupFile);}
                    }
                }
                // update entry and delete source file if source is not kept
                if ($isTestRun){
                    // nothing to do
                } else if ($context['fileError']){
                    $context['Name']=$targetEntry['Name'];
                    $context['sourceFile']=$sourceFile;
                    $context['action']=($keepSource)?'to copy':'to move';
                    $this->oc['logger']->log('error','Failed {action} file "{sourceFile}" with "{fileError}". The entry "{Name}" was not updated.',$context);     
                } else {
                    $context['saveError']=FALSE;
                    if (!empty($targetEntry['__BLACKHOLE__'])){
                        // black hole -> target won't be created
                        $this->addStatistic('black hole',1);
                    } else {
                        // create target
                        [$targetEntry,$context['saveError']]=$this->saveTargetEntry($targetEntry,$isSystemCall);
                    }
                    if ($context['saveError']){
                        // target was not saved -> never delete the source
                        if (is_file($sourceFile)){$this->restoreTargetFile($targetFile,$backupFile);}
                        $this->addStatistic('failed',1);
                        $context+=['Name'=>$targetEntry['Name']??'','sourceTable'=>$sourceEntry['Source'],'sourceEntryId'=>$sourceEntry['EntryId']];
                        $this->oc['logger']->log('error','Failed to save the target of entry "{Name}": {saveError}. The source entry "{sourceTable}", "{sourceEntryId}" was kept.',$context);
                    } else if ($keepSource){
                        $context['copyAttachedFile']=TRUE;
                    } else {
                        $context['movedAttachedFile']=TRUE;
                        $this->deleteEntries(['Source'=>$sourceEntry['Source'],'EntryId'=>$sourceEntry['EntryId']],$isSystemCall);
                    }
                    if ($backupFile && is_file($backupFile)){unlink($backupFile);}
                }
            }
        } else {
            // no write access
            $targetEntry=$sourceEntry;
            $context['noWriteAccess']=TRUE;
        }
        $targetEntry[__FUNCTION__]=$context;
        return $targetEntry;
    }

    /**
    * @return string|bool FALSE if the file was copied completely, the error message otherwise
    */
    public function getFailedStatementCount():int
    {
        return $this->failedStatementCount;
    }

    private function copyFileError(string $sourceFile,string $targetFile):string|bool
    {
        try{
            // copy() returns FALSE on failure, it does not throw an exception
            $success=copy($sourceFile,$targetFile);
            clearstatcache();
            if (!$success || filesize($sourceFile)!==filesize($targetFile)){
                return 'copying the file failed';
            }
        } catch(\Exception $e){
            return $e->getMessage();
        }
        $this->oc['SourcePot\Datapool\Foundation\Filespace']->addStatistic('inserted files',1);
        return FALSE;
    }

    private function restoreTargetFile(string $targetFile,string $backupFile):void
    {
        if (is_file($targetFile)){unlink($targetFile);}
        if ($backupFile && is_file($backupFile)){rename($backupFile,$targetFile);}
    }

    /**
    * @return array The entry and FALSE if the entry was saved or the error message otherwise
    */
    private function saveTargetEntry(array $targetEntry,bool $isSystemCall):array
    {
        $selector=['Source'=>$targetEntry['Source'],'EntryId'=>$targetEntry['EntryId']];
        $failedStatementCount=$this->failedStatementCount;
        try{
            $existingEntry=$this->entryById($selector,TRUE);
            if ($existingEntry && !$this->oc['SourcePot\Datapool\Foundation\Access']->access($existingEntry,'Write',[],$isSystemCall)){
                return [$targetEntry,'no write access to the existing target entry'];
            }
            $savedEntry=$this->updateEntry($targetEntry,$isSystemCall);
            if ($failedStatementCount!==$this->failedStatementCount){
                return [$targetEntry,'database statement failed'];
            }
            if (empty($savedEntry) || empty($this->entryById($selector,TRUE))){
                return [$targetEntry,'target entry is missing'];
            }
        } catch(\Exception $e){
            return [$targetEntry,$e->getMessage()];
        }
        return [$savedEntry,FALSE];
    }

    public function removeFileFromEntry(array $entry,bool $isSystemCall=FALSE):array
    {
        if (!empty($entry['EntryId']) && $this->oc['SourcePot\Datapool\Foundation\Access']->access($entry,'Write',[],$isSystemCall)){
            $file=$this->oc['SourcePot\Datapool\Foundation\Filespace']->selector2file($entry);
            if ($this->removeFile($file)){
                $entry['Params']['File']=NULL;
                return $this->updateEntry($entry,$isSystemCall);
            }
        }
        return $entry;
    }
    
    public function addOrderedListIndexToEntryId(string $primaryKeyValue,int $index):string
    {
        $primaryKeyValue=$this->orderedListComps($primaryKeyValue);
        $primaryKeyValue=array_pop($primaryKeyValue);    
        return str_pad(strval($index),4,'0',STR_PAD_LEFT).'___'.$primaryKeyValue;
    }
    
    public function getOrderedListIndexFromEntryId(string|bool $primaryKeyValue,bool $detectMalFormat=TRUE):int
    {
        if (is_bool($primaryKeyValue)){return 0;}
        $comps=$this->orderedListComps($primaryKeyValue);
        if (count($comps)<2){
            if ($detectMalFormat){
                $this->oc['logger']->log('warning','Invalid EntryId "{EntryId}" supplied to "{function}"',['function'=>__FUNCTION__,'EntryId'=>$primaryKeyValue]);
            }
            return 0;
        }
        $index=array_shift($comps);
        return intval($index);
    }
    
    public function getOrderedListKeyFromEntryId(string $primaryKeyValue):string
    {
        $comps=$this->orderedListComps($primaryKeyValue);
        $key=array_pop($comps);
        return $key;
    }
    
    public function orderedListComps(string $primaryKeyValue):array
    {
        return explode('___',$primaryKeyValue);    
    }

    /**
    * Returns 'moveUpEntryId' or 'moveDownEntryId' if the command moves the entry, '' otherwise.
    */
    private function orderedListMoveCmd(array $cmd,string $entryId):string
    {
        if (($cmd['moveUpEntryId']??'')===$entryId){return 'moveUpEntryId';}
        if (($cmd['moveDownEntryId']??'')===$entryId){return 'moveDownEntryId';}
        return '';
    }

    public function buildOrderedList(array $selector, array $cmd=[]):string
    {
        $olKey=$this->getOrderedListKeyFromEntryId($selector['EntryId']);
        $entrySelector=['Source'=>$selector['Source'],'EntryId'=>'%'.$olKey];
        // create backup of existing ordered list entries including attached files
        // process cmd = 'removeEntryId' | 'singleEntry'
        // index of backupEntries = {2,4,6,8,10,...}, removeEntryId[6] will result in backupEntries = {2,4,8,10,...}
        $backupIndex=0;
        $backupEntries=[];
        $backupOlKey=$this->oc['SourcePot\Datapool\Tools\MiscTools']->getEntryId();
        foreach($this->entryIterator($entrySelector,TRUE,'Read','EntryId',TRUE) as $entry){
            $backupIndex++;
            $entryFile=$this->oc['SourcePot\Datapool\Foundation\Filespace']->selector2file($entry);
            $backupEntryId=$this->addOrderedListIndexToEntryId($backupOlKey,$backupIndex);
            $backupFile=$this->oc['SourcePot\Datapool\Foundation\Filespace']->selector2file(['Source'=>$selector['Source'],'EntryId'=>$backupEntryId]);
            if (($cmd['removeEntryId']??'')===$entry['EntryId']){continue;}
            // create backup entry with attached file
            if (is_file($entryFile)){
                if (!rename($entryFile,$backupFile)){
                    // nothing was deleted yet -> undo and keep the list unchanged
                    foreach($backupEntries as $backupEntry){
                        if (is_file($backupEntry['backupFile'])){rename($backupEntry['backupFile'],$backupEntry['originalFile']);}
                    }
                    $this->oc['logger']->log('error','Function "{class} &rarr; {function}()" failed to move file "{file}", the list was not changed',['class'=>__CLASS__,'function'=>__FUNCTION__,'file'=>$entryFile]);
                    return '';
                }
            }
            $backupEntries[$backupIndex*2]=array_merge($entry,['EntryId'=>$backupEntryId,'backupFile'=>$backupFile,'originalFile'=>$entryFile,'originalEntryId'=>$entry['EntryId'],'olKey'=>$olKey,'cmd'=>$this->orderedListMoveCmd($cmd,$entry['EntryId'])]);
        }
        $this->deleteEntries($entrySelector,TRUE);
        if (empty($backupEntries)){
            $backupEntryId=$this->addOrderedListIndexToEntryId($backupOlKey,1);
            $backupEntries[2]=array_merge($selector,['EntryId'=>$backupEntryId,'backupFile'=>'','originalEntryId'=>$selector['EntryId'],'olKey'=>$olKey,'cmd'=>$this->orderedListMoveCmd($cmd,$selector['EntryId'])]);
        }
        // process cmd ob backed-up list = 'singleEntry' | 'moveUpEntryId' | 'moveDownEntryId'
        // index of backupEntries = {2,4,6,8,10,...}, moveUpEntryId[4] will result in backupEntries = {2,7,6,8,10,...}
        if (!empty($cmd['singleEntry']) && !empty($backupEntries)){$backupEntries=[2=>array_pop($backupEntries)];}
        $backupEntriesCount=count($backupEntries);
        foreach($backupEntries as $sourceIndex=>$backupEntry){
            $backupEntries[$sourceIndex]['isAffectedEntry']=FALSE;
            if ($backupEntry['cmd']==='moveUpEntryId'){
                $targetIndex=$sourceIndex+3;
                $targetIndex=($targetIndex>(($backupEntriesCount+1)*2))?1:$targetIndex;
            } else if ($backupEntry['cmd']==='moveDownEntryId'){
                $targetIndex=$sourceIndex-3;
                $targetIndex=($targetIndex<0)?(($backupEntriesCount*2)+2):$targetIndex;
            } else {
                continue;
            }
            $backupEntries[$targetIndex]=$backupEntries[$sourceIndex];
            $backupEntries[$targetIndex]['isAffectedEntry']=TRUE;
            unset($backupEntries[$sourceIndex]);
            break;
        }
        ksort($backupEntries);
        // create updated ordered list from backupEntries including files
        $entryIndex=0;
        $affectedEntryId='';
        foreach($backupEntries as $backupEntry){
            $entryIndex++;
            $entryId=$this->addOrderedListIndexToEntryId($olKey,$entryIndex);
            $entrySelector=array_merge($entrySelector,['EntryId'=>$entryId]);
            $entryFile=$this->oc['SourcePot\Datapool\Foundation\Filespace']->selector2file($entrySelector);
            if (is_file($backupEntry['backupFile']??'')){
                if (!rename($backupEntry['backupFile'],$entryFile)){
                    $this->oc['logger']->log('error','Function "{class} &rarr; {function}()" failed to move file "{backupFile}" to "{file}"',['class'=>__CLASS__,'function'=>__FUNCTION__,'backupFile'=>$backupEntry['backupFile'],'file'=>$entryFile]);
                }
            }
            $entry=array_merge($backupEntry,['EntryId'=>$entryId]);
            if ($backupEntry['isAffectedEntry']){
                $affectedEntryId=$entryId;
            }
            $entry=$this->updateEntry($entry,FALSE);
        }
        return $affectedEntryId;
    }

}
?>
