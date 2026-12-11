<?php

namespace App\Mappers\Reports;

use Illuminate\Support\Facades\DB;

class JLRContributionMapper
{
    //

    public function yearList()
    {   
        //SELECT DISTINCT YEAR(date_from) AS fy FROM payroll_period 
        // $result = $this->model->select(DB::raw("DISTINCT YEAR(date_from) AS fy"))->from('payroll_period')
        //             ->orderBy("fy","asc");
        // return $result->get();         
        
        $result = DB::table('payroll_period')
        ->select(DB::raw("DISTINCT YEAR(date_from) AS fy"))
        ;

        return $result->get();

    }

    public function generate($year, $month,$emp_level)
    {

        if($emp_level == 'confi'){
            $locations = DB::table('employees')->select(DB::raw("distinct locations.*"))
            ->join('payrollregister_posted_s','payrollregister_posted_s.biometric_id','=','employees.biometric_id')
            ->join('locations','employees.location_id','=','locations.id')
            ->whereRaw("payrollregister_posted_s.period_id in (select id from payroll_period where month(date_from) = ".$month." and year(date_from) = ".$year.")")
            ->where('employees.emp_level','<',5)
            ->where('employees.job_title_id','!=',130)
            ->orderBy('employees.location_id','asc')
            ->get();

            $emp_level_qry = " AND employees.emp_level < 5 ";
        }
        else{ 
            $locations = DB::table('employees')->select(DB::raw("distinct locations.*"))
            ->join('payrollregister_posted_s','payrollregister_posted_s.biometric_id','=','employees.biometric_id')
            ->join('locations','employees.location_id','=','locations.id')
            ->whereRaw("payrollregister_posted_s.period_id in (select id from payroll_period where month(date_from) = ".$month." and year(date_from) = ".$year.")")
            ->where('employees.emp_level','=',5)
            ->where('employees.job_title_id','!=',130)
            ->orderBy('employees.location_id','asc')
            ->get();

            $emp_level_qry = " AND employees.emp_level = 5 ";

        }
       

        // $contri = DB::table("payrollregister_posted_s")
        // ->select(DB::raw("biometric_id,sum(ifnull(sss_prem,0)) as sss_prem,sum(ifnull(phil_prem,0)) as phil_prem,sum(ifnull(payrollregister_posted_s.hdmf_contri,0)) as hdmf_contri,er_share,ec"))
        // ->join('payroll_period','payrollregister_posted_s.period_id','=','payroll_period.id')
        // ->leftJoin('hris_sss_table_2025','ee_share','=','payrollregister_posted_s.sss_prem')
        // ->whereRaw("month(date_from) = $month and year(date_from) = $year")
        // ->groupBy('biometric_id');

        // dd($contri->toSql(),$contri->getBindings());

        $contri = "SELECT * FROM (
            SELECT period_id,payrollregister_posted_s.biometric_id,SUM(IFNULL(sss_prem,0)) AS sss_prem,SUM(IFNULL(phil_prem,0)) AS phil_prem,SUM(IFNULL(payrollregister_posted_s.hdmf_contri,0)) AS hdmf_contri, SUM(IFNULL(payrollregister_posted_s.sss_wisp,0)) AS sss_wisp
            FROM payrollregister_posted_s 
            INNER JOIN `payroll_period` ON `payrollregister_posted_s`.`period_id` = `payroll_period`.`id` 
            INNER JOIN `employees` on employees.biometric_id = payrollregister_posted_s.biometric_id 
            WHERE MONTH(date_from) = $month AND YEAR(date_from) = $year ".$emp_level_qry."
            GROUP BY `biometric_id`
            ) AS table1
            LEFT JOIN (SELECT DISTINCT ec,er_share,ee_share,mpf_ee,mpf_er FROM hris_sss_table_2025) AS table2 ON `table2`.`ee_share` = table1.sss_prem AND table2.mpf_ee = table1.sss_wisp";

        // $contri = DB::select($contri_qry);

      
        foreach($locations as $location)
        {
           
            if($emp_level == 'confi'){

                $employees = DB::table('payrollregister_posted_s')
                ->select(DB::raw("payrollregister_posted_s.biometric_id,departments.dept_code,job_titles.job_title_name,contri.sss_wisp,contri.mpf_er,concat(
                    ifnull(`employees`.`lastname`, ''),
                    ', ',
                    ifnull(`employees`.`firstname`, ''),
                    ' ',
                    ifnull(`employees`.`suffixname`, ''),
                    ' ',
                    ifnull(`employees`.`middlename`, '')
                ) AS `employee_name`,
                employees.lastname,employees.firstname,employees.middlename,contri.sss_prem,contri.phil_prem,contri.hdmf_contri,er_share,ec,tin_no,phic_no,sss_no,hdmf_no"))
                ->join('employees','payrollregister_posted_s.biometric_id','=','employees.biometric_id')
                ->leftJoinSub($contri,'contri','contri.biometric_id','=','employees.biometric_id')

                ->leftJoin('departments','departments.id','=','employees.dept_id')
                ->leftJoin('job_titles','job_titles.id','=','employees.job_title_id')
                ->where('employees.location_id',$location->id)
                ->where("employees.emp_level",'<','5')
                ->where("employees.job_title_id",'!=',130)
                ->orderBy('lastname','asc')
                ->orderBy('firstname','asc')
                ->groupBy('biometric_id')
                ->get();

        
            }else{
                $employees = DB::table('payrollregister_posted_s')
                ->select(DB::raw("payrollregister_posted_s.biometric_id,departments.dept_code,job_titles.job_title_name,contri.sss_wisp,contri.mpf_er,concat(
                        ifnull(`employees`.`lastname`, ''),
                        ', ',
                        ifnull(`employees`.`firstname`, ''),
                        ' ',
                        ifnull(`employees`.`suffixname`, ''),
                        ' ',
                        ifnull(`employees`.`middlename`, '')
                    ) AS `employee_name`,
                    employees.lastname,employees.firstname,employees.middlename,contri.sss_prem,contri.phil_prem,contri.hdmf_contri,er_share,ec,tin_no,phic_no,sss_no,hdmf_no"))
                ->join('employees','payrollregister_posted_s.biometric_id','=','employees.biometric_id')
                ->joinSub($contri,'contri','contri.biometric_id','=','employees.biometric_id')
                
                ->join('departments','departments.id','=','employees.dept_id')
                ->join('job_titles','job_titles.id','=','employees.job_title_id')
                ->where('employees.location_id',$location->id)
                ->where("employees.emp_level",'=','5')
                ->where("employees.job_title_id",'!=',130)
                ->orderBy('lastname','asc')
                ->orderBy('firstname','asc')
                ->groupBy('biometric_id')
                ->get();
            }
           

            $location->employees = $employees;
        }

        return $locations;
    
    }

    public function getChanges($year, $month,$emp_level,$type)
    {
      
        /*
            1 = SSS
            2 = HDMF
            3 = PHIL
        */

        if($month == 1)
        {
            $previous_month = 12;
            $previous_year = $year - 1;
        }
        else{
            $previous_month = $month - 1;
            $previous_year = $year;
        }

        $deleted = DB::select("	
            SELECT DISTINCT employees.biometric_id,lastname,firstname,'Deleted' as whathappened FROM payrollregister_posted_s 
            inner join employees on payrollregister_posted_s.biometric_id = employees.biometric_id
            inner join payroll_period on period_id = payroll_period.id
            where month(payroll_period.date_from) =  $previous_month 
            and year(payroll_period.date_from) = $previous_year 
            and employees.biometric_id not in (
                SELECT biometric_id FROM payrollregister_posted_s 
                INNER JOIN payroll_period ON period_id = payroll_period.id
                WHERE MONTH(payroll_period.date_from) = $month AND YEAR(payroll_period.date_from) = $year
            );
        ");

        $added = DB::select("	
            SELECT DISTINCT employees.biometric_id,lastname,firstname,'Added' as whathappened FROM payrollregister_posted_s 
            inner join employees on payrollregister_posted_s.biometric_id = employees.biometric_id
            inner join payroll_period on period_id = payroll_period.id
            where month(payroll_period.date_from) =  $month 
            and year(payroll_period.date_from) = $year 
            and employees.biometric_id not in (
                SELECT biometric_id FROM payrollregister_posted_s 
                INNER JOIN payroll_period ON period_id = payroll_period.id
                WHERE MONTH(payroll_period.date_from) = $previous_month AND YEAR(payroll_period.date_from) = $previous_year
            );
        ");

        return [
            'deleted' => $deleted,
            'added' => $added
        ];
    }

    public function generateS($year, $month,$emp_level)
    {

        if($emp_level == 'confi'){
            $emp_level_qry = " AND employees.emp_level < 5 ";
        }
        else{
            $emp_level_qry = " AND employees.emp_level = 5 ";
        }
       

        $contri = "SELECT * FROM (
            SELECT period_id,payrollregister_posted_s.biometric_id,SUM(IFNULL(sss_prem,0)) AS sss_prem,SUM(IFNULL(phil_prem,0)) AS phil_prem,SUM(IFNULL(payrollregister_posted_s.hdmf_contri,0)) AS hdmf_contri, SUM(IFNULL(payrollregister_posted_s.sss_wisp,0)) AS sss_wisp
            FROM payrollregister_posted_s 
            INNER JOIN `payroll_period` ON `payrollregister_posted_s`.`period_id` = `payroll_period`.`id` 
            INNER JOIN `employees` on employees.biometric_id = payrollregister_posted_s.biometric_id 
            WHERE MONTH(date_from) = $month AND YEAR(date_from) = $year ".$emp_level_qry." and employees.job_title_id != 130
            GROUP BY `biometric_id`
            ) AS table1
            LEFT JOIN (SELECT DISTINCT ec,er_share,ee_share,mpf_ee,mpf_er FROM hris_sss_table_2025) AS table2 ON `table2`.`ee_share` = table1.sss_prem AND table2.mpf_ee = table1.sss_wisp";


        // foreach($locations as $location)
        // {
            $employees = DB::table('payrollregister_posted_s')
             ->select(DB::raw("payrollregister_posted_s.biometric_id,departments.dept_code,job_titles.job_title_name,contri.sss_wisp,contri.mpf_er,concat(
                    ifnull(`employees`.`lastname`, ''),
                    ', ',
                    ifnull(`employees`.`firstname`, ''),
                    ' ',
                    ifnull(`employees`.`suffixname`, ''),
                    ' ',
                    ifnull(`employees`.`middlename`, '')
                ) AS `employee_name`,
                employees.lastname,employees.firstname,employees.middlename,contri.sss_prem,contri.phil_prem,contri.hdmf_contri,er_share,ec,tin_no,phic_no,sss_no,hdmf_no"))
            ->join('employees','payrollregister_posted_s.biometric_id','=','employees.biometric_id')
            ->joinSub($contri,'contri','contri.biometric_id','=','employees.biometric_id')
            
            ->join('departments','departments.id','=','employees.dept_id')
            ->join('job_titles','job_titles.id','=','employees.job_title_id')
            // ->where('employees.location_id',$location->id)
            ->orderBy('lastname','asc')
            ->orderBy('firstname','asc')
            ->groupBy('biometric_id')
            ->get();

        // }

        return $employees;
    
    }
}
