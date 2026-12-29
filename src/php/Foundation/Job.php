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

class Job{
    
    private const INIT_TIME_BETWEEN_RUNS=[
        'SourcePot\Datapool\Foundation\Database'=>77,
        'SourcePot\Datapool\Foundation\Logger'=>600,
        'SourcePot\Datapool\Calendar\Calendar'=>266,
        'SourcePot\Datapool\GenericApps\Feeds'=>533,
    ];

    private const LOCK_FILE_NAME='job.lock';

    private $oc=[];
    private $lockHandle=NULL;
    private $runningJob=NULL;

    // a job which exceeds the PHP time limit gets twice the time with each further attempt, i.e. up to 2^3 times the PHP time limit
    private const MAX_TIME_LIMIT_EXTENSIONS=3;
    
    public function __construct(array $oc)
    {
        $this->oc=$oc;
    }

    public function loadOc(array $oc):void
    {
        $this->oc=$oc;
    }

    /**
    * @return array The method runs the most overdue job, updates the job setting, adds generated webpage refrenced by the key "page html" to the provided array and returns the completed array.
    */
    public function trigger(array $arr):array
    {
        $arr['run']=$arr['run']??'';
        $arr['page html']=$this->oc['SourcePot\Datapool\Tools\HTMLbuilder']->element(['tag'=>'h1','element-content'=>'Job processing triggered']);
        // only one job processing at a time, the lock is held until the job settings are saved
        if (!$this->acquireLock()){
            $arr['page html'].=$this->oc['SourcePot\Datapool\Tools\HTMLbuilder']->element(['tag'=>'p','element-content'=>'Skipped, other job processing still running']);
            return $arr;
        }
        $jobUser=$this->oc['SourcePot\Datapool\Foundation\Database']->hasEntry(['Source'=>$this->oc['SourcePot\Datapool\Foundation\User']->getEntryTable(),'Group'=>'Job'],TRUE);
        if (empty($jobUser)){
            $arr['page html'].=$this->oc['SourcePot\Datapool\Tools\HTMLbuilder']->element(['tag'=>'p','element-content'=>'Skipped, system job account missing']);
            $this->releaseLock();
            return $arr;
        } else {
            $this->oc['SourcePot\Datapool\Foundation\User']->loginUser($jobUser);
        }
        $context=['class'=>__CLASS__,'function'=>__FUNCTION__];
        $pageTimeZone=\SourcePot\Datapool\Root::getUserTimezone();
        // all jobs settings - remove non-existing job methods and add new job methods
        $jobs=['due'=>[],'undue'=>[]];
        $allJobsSettingInitContent=['class'=>'','method'=>'job','Last run'=>time(),'Min time in sec between each run'=>600,'Last run time consumption [ms]'=>0];
        $allJobsSettingInitContent['Last run date']=$this->oc['SourcePot\Datapool\Tools\MiscTools']->getDateTime('now','',$pageTimeZone);
        $allJobsSetting=['Source'=>$this->oc['SourcePot\Datapool\AdminApps\Settings']->getEntryTable(),'Group'=>'Job processing','Folder'=>'All jobs','Name'=>'Timing','Owner'=>'SYSTEM'];
        $allJobsSetting=$this->oc['SourcePot\Datapool\Tools\MiscTools']->addEntryId($allJobsSetting,['Source','Group','Folder','Name'],0);
        $allJobsSetting=$this->oc['SourcePot\Datapool\Foundation\Access']->addRights($allJobsSetting,'ALL_R','ADMIN_R');
        $allJobsSetting=$this->oc['SourcePot\Datapool\Foundation\Database']->entryByIdCreateIfMissing($allJobsSetting,TRUE);
        $allJobsSettingContent=$allJobsSetting['Content'];
        $allJobsSetting['Content']=[];
        foreach($this->oc['SourcePot\Datapool\Root']->getImplementedInterfaces('SourcePot\Datapool\Interfaces\Job') as $class){
            if (isset($allJobsSettingContent[$class])){
                $allJobsSetting['Content'][$class]=$allJobsSettingContent[$class];
            } else {
                $allJobsSettingInitContent['class']=$class;
                $allJobsSettingInitContent['Min time in sec between each run']=self::INIT_TIME_BETWEEN_RUNS[$class]??(mt_rand(360,4320)*10);
                $allJobsSetting['Content'][$class]=$allJobsSettingInitContent;
            }
            ksort($allJobsSetting['Content'][$class]);
            if (empty($arr['run'])){
                // get job based on which is overdue
                // an incomplete job is continued as soon as no other job is more overdue
                $minTime=empty($allJobsSetting['Content'][$class]['Continue'])?$allJobsSetting['Content'][$class]['Min time in sec between each run']:0;
                $dueTime=time()-($allJobsSetting['Content'][$class]['Last run']+$minTime);
                if ($dueTime>0){
                    $jobs['due'][$class]=$dueTime;
                } else {
                    $jobs['undue'][$class]=$dueTime;
                }
            } else {
                // specific job requested
                if ($class==$arr['run']){
                    $jobs['due'][$class]=10;
                } else {
                    $jobs['undue'][$class]=0;
                }
            }
        }
        // get most overdue job
        if (empty($jobs['due'])){
            $matrix=$this->oc['SourcePot\Datapool\Tools\MiscTools']->arr2matrix($jobs);
            $arr['page html'].=$this->oc['SourcePot\Datapool\Tools\HTMLbuilder']->table(['matrix'=>$matrix,'caption'=>'Jobs','keep-element-content'=>TRUE,'hideKeys'=>TRUE]);
            $arr['jobVars']=[]; 
        } else {
            arsort($jobs['due']);
            reset($jobs['due']);
            $dueJob=key($jobs['due']);
            $dueMethod=$allJobsSetting['Content'][$dueJob]['method'];
            // job var space and run job
            $jobVars=[
                'Source'=>$this->oc['SourcePot\Datapool\AdminApps\Settings']->getEntryTable(),
                'Group'=>'Job processing','Folder'=>'Var space',
                'Name'=>$dueJob,
                'Type'=>$this->oc['SourcePot\Datapool\AdminApps\Settings']->getEntryTable(),
                'Content'=>[],
                ];
            $jobVars=$this->oc['SourcePot\Datapool\Tools\MiscTools']->addEntryId($jobVars,['Source','Group','Folder','Name'],'0','',FALSE);
            $jobVars=$this->oc['SourcePot\Datapool\Foundation\Access']->addRights($jobVars,'ADMIN_R','ADMIN_R');
            $jobVars=$this->oc['SourcePot\Datapool\Foundation\Database']->entryByIdCreateIfMissing($jobVars,TRUE);
            // save the start first, a job aborted by PHP or the server must not block all other jobs
            $timeouts=intval($allJobsSetting['Content'][$dueJob]['Timeouts in a row']??0);
            $allJobsSetting['Content'][$dueJob]['Last run']=time();
            $allJobsSetting['Content'][$dueJob]['Last run date']=$this->oc['SourcePot\Datapool\Tools\MiscTools']->getDateTime('now','',$pageTimeZone);
            $allJobsSetting['Content'][$dueJob]['Last run status']='Started, not finished';
            $allJobsSetting['Content'][$dueJob]['Continue']=0;
            $this->oc['SourcePot\Datapool\Foundation\Database']->updateEntry($allJobsSetting,TRUE);
            $this->extendTimeLimit($timeouts);
            if ($this->runningJob===NULL){register_shutdown_function([$this,'jobShutdown']);}
            $this->runningJob=['active'=>TRUE,'class'=>$dueJob,'timeouts'=>$timeouts,'allJobsSetting'=>$allJobsSetting,'jobVars'=>$jobVars];
            $jobStatus='OK';
            $jobStartTime=hrtime(TRUE);
            $this->oc['SourcePot\Datapool\Foundation\Database']->resetStatistic();
            try{
                $jobVars['Content']=$this->oc[$dueJob]->$dueMethod($jobVars['Content']);
                $arr['page html'].=$jobVars['Content']['html']??'';
                if (!empty($jobVars['Content']['cntr']['incompleteRun'])){
                    $jobStatus='Incomplete, will be continued';
                    $allJobsSetting['Content'][$dueJob]['Continue']=1;
                } else if (!empty($jobVars['Content']['cntr']['stepFailed'])){
                    $jobStatus='Error, step skipped';
                }
            } catch(\Throwable $e){
                $context['dueJob']=$dueJob;
                $context['msg']=$e->getMessage();
                $this->oc['logger']->log('error','"{class}→{function}()": job "{dueJob}" failed with "{msg}".',$context);
                $jobStatus='Error: '.mb_substr($context['msg'],0,200);
                $jobVars['Content']=$this->getJobVarsOnError($dueJob)??$jobVars['Content'];
            }
            $this->runningJob['active']=FALSE;
            $allJobsSetting['Content'][$dueJob]['Last run status']=$jobStatus;
            $allJobsSetting['Content'][$dueJob]['Timeouts in a row']=0;
            $jobStatistic=$this->oc['SourcePot\Datapool\Foundation\Database']->getStatistic();
            $allJobsSetting['Content'][$dueJob]['Last run']=time();
            $allJobsSetting['Content'][$dueJob]['Last run date']=$this->oc['SourcePot\Datapool\Tools\MiscTools']->getDateTime('now','',$pageTimeZone);
            $allJobsSetting['Content'][$dueJob]['Last run time consumption [ms]']=round((hrtime(TRUE)-$jobStartTime)/1000000);
            // update signal
            $timeConsumption=$allJobsSetting['Content'][$dueJob]['Last run time consumption [ms]'];
            $description='Time used in miliseconds to run this job';
            $this->oc['SourcePot\Datapool\Foundation\Signals']->updateSignal(__CLASS__,__FUNCTION__,'Time consumption [ms]',$timeConsumption,'float',['label'=>$dueJob,'description'=>$description]);
            // update job vars
            $jobVars=$this->oc['SourcePot\Datapool\Foundation\Database']->updateEntry($jobVars,TRUE);
            // show results
            $matrix=$this->oc['SourcePot\Datapool\Tools\MiscTools']->arr2matrix($allJobsSetting['Content'][$dueJob]);
            $arr['page html'].=$this->oc['SourcePot\Datapool\Tools\HTMLbuilder']->table(['matrix'=>$matrix,'caption'=>'Job done ['.$dueJob.']','keep-element-content'=>TRUE,'hideKeys'=>TRUE]);
            $matrix=$this->oc['SourcePot\Datapool\Tools\MiscTools']->arr2matrix($jobStatistic);
            $arr['page html'].=$this->oc['SourcePot\Datapool\Tools\HTMLbuilder']->table(['matrix'=>$matrix,'caption'=>'Job statistic','keep-element-content'=>TRUE,'hideKeys'=>TRUE]);
            ksort($allJobsSetting['Content'][$dueJob]);
            $arr['jobVars']=$jobVars['Content'];
        }
        $this->oc['SourcePot\Datapool\Foundation\Database']->updateEntry($allJobsSetting,TRUE);
        $this->oc['SourcePot\Datapool\Components\Logout']->logoutUser();
        $this->releaseLock();
        return $arr;
    }

    /**
    * Called by PHP when the script ends. If the job was aborted by a fatal error, the reason is saved and logged.
    * Time limit exceeded: the job is called again after its regular interval with more time. Any other error: the item causing the error is skipped.
    */
    public function jobShutdown():void
    {
        if (empty($this->runningJob['active'])){return;}
        $this->runningJob['active']=FALSE;
        self::prepareShutdown();
        $error=error_get_last();
        $class=$this->runningJob['class'];
        $allJobsSetting=$this->runningJob['allJobsSetting'];
        $context=['class'=>__CLASS__,'function'=>__FUNCTION__,'dueJob'=>$class,'msg'=>$error['message']??'unknown reason'];
        try{
            if (self::isTimeLimitError($error)){
                $timeouts=$this->runningJob['timeouts']+1;
                $context['timeouts']=$timeouts;
                $allJobsSetting['Content'][$class]['Timeouts in a row']=$timeouts;
                $allJobsSetting['Content'][$class]['Last run status']='Time limit exceeded, will be called again';
                $this->oc['logger']->log(($timeouts>self::MAX_TIME_LIMIT_EXTENSIONS)?'error':'warning','"{class}→{function}()": job "{dueJob}" exceeded the time limit {timeouts} time(s) in a row, it will be called again: "{msg}".',$context);
            } else {
                $allJobsSetting['Content'][$class]['Timeouts in a row']=0;
                $allJobsSetting['Content'][$class]['Last run status']='Error: '.mb_substr($context['msg'],0,200);
                $this->oc['logger']->log('error','"{class}→{function}()": job "{dueJob}" was aborted with "{msg}".',$context);
                $jobVars=$this->runningJob['jobVars'];
                $jobVars['Content']=$this->getJobVarsOnError($class);
                if ($jobVars['Content']!==NULL){
                    $this->oc['SourcePot\Datapool\Foundation\Database']->updateEntry($jobVars,TRUE);
                }
            }
            $this->oc['SourcePot\Datapool\Foundation\Database']->updateEntry($allJobsSetting,TRUE);
        } catch(\Throwable $e){
            // the start of the job was already saved, i.e. other jobs are not blocked
            error_log(__CLASS__.': '.$e->getMessage());
        }
    }

    /**
    * Provides time and memory to save the state after a fatal error.
    */
    public static function prepareShutdown():void
    {
        set_time_limit(60);
        if (ini_get('memory_limit')!=='-1'){
            ini_set('memory_limit',strval(memory_get_usage(TRUE)+134217728));
        }
    }

    public static function isTimeLimitError(?array $error):bool
    {
        return ($error['type']??0)===E_ERROR && str_starts_with($error['message']??'','Maximum execution time');
    }

    private function extendTimeLimit(int $timeouts):void
    {
        $timeLimit=intval(ini_get('max_execution_time'));
        if ($timeLimit>0 && $timeouts>0){
            set_time_limit($timeLimit*(2**min($timeouts,self::MAX_TIME_LIMIT_EXTENSIONS)));
        }
    }

    /**
    * @return array|null Job vars without the item causing the error, if the job works through a list and provides them
    */
    private function getJobVarsOnError(string $class):?array
    {
        return method_exists($this->oc[$class],'getJobVarsOnError')?$this->oc[$class]->getJobVarsOnError():NULL;
    }

    /**
    * @return bool TRUE if the job lock was acquired, FALSE if another job processing holds it. The lock is released by releaseLock() or automatically when the script ends.
    */
    private function acquireLock():bool
    {
        $lockFile=$GLOBALS['dirs']['setup'].self::LOCK_FILE_NAME;
        $handle=fopen($lockFile,'c');
        if ($handle===FALSE){
            $this->oc['logger']->log('error','"{class}→{function}()": failed to open lock file "{lockFile}".',['class'=>__CLASS__,'function'=>__FUNCTION__,'lockFile'=>$lockFile]);
            return FALSE;
        }
        if (!flock($handle,LOCK_EX|LOCK_NB)){
            fclose($handle);
            return FALSE;
        }
        $this->lockHandle=$handle;
        return TRUE;
    }

    private function releaseLock():void
    {
        if ($this->lockHandle===NULL){return;}
        flock($this->lockHandle,LOCK_UN);
        fclose($this->lockHandle);
        $this->lockHandle=NULL;
    }
    
    public function getJobOverview(array $arr):array
    {
        if (!isset($arr['html'])){$arr['html']='';}
        $arr['selector']['Folder']='All jobs';
        $arr['selector']['Name']='Timing';
        foreach($this->oc['SourcePot\Datapool\Foundation\Database']->entryIterator($arr['selector'],TRUE,'Read') as $jobEntry){
            if ($jobEntry['isSkipRow']){continue;}
            break;
        }
        $matrix=[];
        if (!empty($jobEntry)){
            foreach($jobEntry['Content'] as $class=>$infoArr){
                $age=time()-$infoArr['Last run'];
                $matrix[$age]=[
                    'Class'=>$class,
                    'Age [sec]'=>$age,
                    'Last run'=>$this->oc['SourcePot\Datapool\Calendar\Calendar']->getTimeDiff('now','@'.$infoArr['Last run']),
                    'Last run status'=>$infoArr['Last run status']??'',
                    'Last run time consumption [ms]'=>$infoArr['Last run time consumption [ms]'],
                    'Min time in sec between each run [sec]'=>$infoArr['Min time in sec between each run'],
                ];
            }
        }
        ksort($matrix);
        $arr['html'].=$this->oc['SourcePot\Datapool\Tools\HTMLbuilder']->table(['matrix'=>$matrix,'hideHeader'=>FALSE,'hideKeys'=>TRUE,'keep-element-content'=>TRUE,'caption'=>'Overview jobs','style'=>['clear'=>'both']]);
        $matrix=['Values'=>$this->oc['SourcePot\Datapool\Root']->getLoadAvg()];
        $arr['html'].=$this->oc['SourcePot\Datapool\Tools\HTMLbuilder']->table(['matrix'=>$matrix,'hideHeader'=>FALSE,'hideKeys'=>TRUE,'keep-element-content'=>FALSE,'caption'=>'Average server load','style'=>['clear'=>'both']]);
        return $arr;
    }

}
?>
