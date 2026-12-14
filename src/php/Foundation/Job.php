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
                $dueTime=time()-($allJobsSetting['Content'][$class]['Last run']+$allJobsSetting['Content'][$class]['Min time in sec between each run']);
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
            $jobStartTime=hrtime(TRUE);
            $this->oc['SourcePot\Datapool\Foundation\Database']->resetStatistic();
            try{
                $jobVars['Content']=$this->oc[$dueJob]->$dueMethod($jobVars['Content']);
                $arr['page html'].=$jobVars['Content']['html']??'';
            } catch(\Throwable $e){
                $context['dueJob']=$dueJob;
                $context['msg']=$e->getMessage();
                $this->oc['logger']->log('error','"{class}→{function}()": job "{dueJob}" failed with "{msg}".',$context);
            }            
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