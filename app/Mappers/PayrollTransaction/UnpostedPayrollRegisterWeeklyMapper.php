<?php

namespace App\Mappers\PayrollTransaction;

use App\Mappers\Mapper as AbstractMapper;
use App\Libraries\Filters;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;

class UnpostedPayrollRegisterWeeklyMapper extends AbstractMapper {
    
    protected $modelClassName = 'App\Models\PayrollTransaction\UnpostedPayrollRegisterWeekly';
    protected $rules = [
    	
    ];

    public function compute($period_id)
    {
        /*
        $result = DB::select("SELECT m.biometric_id,m.period_id,e.basic_salary,SUM(reg_day) AS n_days,SUM(overtime_hrs) n_ot,name_vw.employee_name,IFNULL(earnings,0.00) earnings,IFNULL(deductions,0.00) deductions
        FROM manual_dtr m 
        INNER JOIN manual_dtr_details d ON m.id = d.header_id
        INNER JOIN employee_names_vw AS name_vw ON m.biometric_id = name_vw.biometric_id
        INNER JOIN employees AS e ON m.biometric_id = e.biometric_id
        LEFT JOIN unposted_weekly_compensation AS comp ON m.biometric_id = comp.biometric_id AND m.period_id = comp.period_id
        WHERE m.period_id = $period_id
        GROUP BY m.biometric_id,m.period_id,e.basic_salary,name_vw.employee_name,e.lastname,e.firstname,earnings,deductions
        ORDER BY e.lastname,e.firstname;");
        */
        $result = DB::select("SELECT m.biometric_id,o.id AS period_id,e.basic_salary,
        SUM(ifnull(ndays,0)) AS n_days,
        SUM(over_time) n_ot,name_vw.employee_name,IFNULL(earnings,0.00) earnings,IFNULL(deductions,0.00) deductions,IFNULL(retro_pay,0.00) retro_pay,
        SUM(IF(IFNULL(sphol_hrs,0)>0,1,0)) sp,
        SUM(IFNULL(sphol_hrs,0)) AS sphol_hrs,
        -- SUM(IF(IFNULL(reghol_hrs,0)>0,1,0)) AS reghol,
        SUM(IFNULL(reghol_pay,0)) AS reghol,
        SUM(IFNULL(reghol_hrs,0)) AS reghol_hrs,
        SUM(IFNULL(sphol_ot,0)) AS sphol_ot,
        SUM(IFNULL(reghol_ot,0)) AS reghol_ot,
        SUM(IFNULL(restday_hrs,0)) AS restday_hrs,
        SUM(IFNULL(restday_ot,0)) AS restday_ot
        FROM edtr m
        INNER JOIN payroll_period_weekly o ON m.dtr_date BETWEEN o.date_from AND o.date_to
        INNER JOIN employee_names_vw AS name_vw ON m.biometric_id = name_vw.biometric_id
        INNER JOIN employees AS e ON m.biometric_id = e.biometric_id
        LEFT JOIN unposted_weekly_compensation AS comp ON m.biometric_id = comp.biometric_id AND o.id = comp.period_id
        WHERE o.id =  $period_id
        AND e.exit_status = 1
        AND e.pay_type = 3
        GROUP BY m.biometric_id,o.id,e.basic_salary,name_vw.employee_name,e.lastname,e.firstname,earnings,deductions
        ORDER BY e.lastname,e.firstname;");

        $tmp_payreg = [];

        foreach($result as $line)
        {
            if($line->n_days>0){
                $hr_rate =  ($line->basic_salary/8);
                $ot_amount = round($line->n_ot * $hr_rate ,2);
                $basic_pay = round($line->basic_salary * $line->n_days,2);
                $sp = round($line->basic_salary * $line->sp,2);
                $sp_hrs = round((($line->basic_salary/8) * $line->sphol_hrs) * 0.3,2);

                $reghol = round($line->basic_salary * $line->reghol,2);
                $sphol_ot_amount =  round((($line->basic_salary/8) * $line->sphol_ot) * 1.69,2);
                
                $rd = round($line->restday_hrs * ($hr_rate * 1.3),2);
                $rd_ot = round($line->restday_ot * ($hr_rate * 1.69),2);

                $reghol_amount = $reghol + round($hr_rate * $line->reghol_hrs,2);
                $reg_ot_amount = round($line->reghol_ot * $hr_rate * 2.6,2);
                //$gross_pay = $ot_amount + $basic_pay + $line->earnings;
                
                $gross_pay = ($sp + $sp_hrs + $sphol_ot_amount) 
                    + ( $reghol + $reghol_amount + $reg_ot_amount ) 
                    + ( $rd + $rd_ot ) 
                    + $basic_pay + $line->earnings + $line->retro_pay;

                array_push($tmp_payreg,[
                    'biometric_id' => $line->biometric_id,
                    'period_id' => $line->period_id,
                    'daily_rate' =>  $line->basic_salary,
                    'days' => $line->n_days,
                    'ot' => $line->n_ot,
                    'ot_amount' => $ot_amount,
                    'basic_pay' => $basic_pay,
                    'earnings' => $line->earnings,
                    'gross_pay' => $gross_pay,
                    'deductions' => $line->deductions,
                    'retro_pay' => $line->retro_pay,
                    'restday' => $line->restday_hrs,
                    'restday_amount' => $rd,
                    'restday_ot' => $line->restday_ot,
                    'restday_ot_amount' => $rd_ot,
                    'sp' => $line->sp,
                    'sp_hrs' =>  $line->sphol_hrs,
                    'sp_amount' => $sp + $sp_hrs,
                    'sp_ot' => $line->sphol_ot,
                    'sp_ot_amount' => $sphol_ot_amount,
                    'reghol' => $line->reghol,
                    'reghol_amount' => $reghol_amount,
                    'reghol_ot' => $line->reghol_ot,
                    'reghol_hrs' => $line->reghol_hrs,
                    'reghol_ot_amount' => $reg_ot_amount,
                    'net_pay' => $gross_pay - $line->deductions

                ]);
            }
            

        }
        
        $flag = DB::table('payrollregister_unposted_weekly')->where('period_id', $period_id)->delete();
       
        if(!is_object($flag)){
            
            DB::table('payrollregister_unposted_weekly')->insertOrIgnore($tmp_payreg);
        }
        

    }

    public function showComputed($period_id)
    {
       
        $division = $this->model->select('division_id','div_name')->from('employees')
                    ->join('divisions','divisions.id','=','employees.division_id')
                    ->where('exit_status',1)
                    ->where('pay_type',3)
                    ->orderBy('division_id','asc')
                    ->distinct()
                    ->get();
        
        foreach($division as $idiv)
        {
            $department = $this->model->select('departments.id','dept_name')->from('employees')
                ->join('departments','departments.id','=','employees.dept_id')
                ->where('exit_status',1)
                ->where('pay_type',3)
                ->where('employees.division_id',$idiv->division_id)
                ->distinct()
                ->get();

            $idiv->dept = $department;
            
            foreach($department as $dept)
            {
                $employees = DB::select("SELECT name_vw.employee_name,m.* FROM payrollregister_unposted_weekly AS m
                INNER JOIN employee_names_vw AS name_vw ON m.biometric_id = name_vw.biometric_id
                INNER JOIN employees AS e ON m.biometric_id = e.biometric_id
                WHERE m.period_id  = $period_id AND e.division_id = $idiv->division_id AND e.dept_id = $dept->id
                ORDER BY e.lastname,e.firstname");

                $dept->employees = $employees;
            }
        }



        // $result = DB::select("SELECT name_vw.employee_name,m.* FROM payrollregister_unposted_weekly AS m
        // INNER JOIN employee_names_vw AS name_vw ON m.biometric_id = name_vw.biometric_id
        // INNER JOIN employees AS e ON m.biometric_id = e.biometric_id
        // WHERE m.period_id  = $period_id
        // ORDER BY e.lastname,e.firstname");

        return $division;
    }

    public function postPayroll($period_id)
    {
        $user = Auth::user();
        $result = $this->model->select()->from('payrollregister_unposted_weekly')
        ->where('user_id',$user->id)
        ->where('period_id',$period_id)->get()->toArray();
        $tmp_array = [];
        $comp_array = [];

        $tmp_installments = [];
        $tmp_govloans = [];

        $installments = DB::table('unposted_installments_sg')
                    ->select('period_id','biometric_id','deduction_type','amount','deduction_id','emp_level','user_id')
                    ->where('period_id',$period_id)
                    ->where('user_id',$user->id)
                    ->get()->toArray();

        $govloans = DB::table('unposted_loans_sg')
                    ->select('period_id','biometric_id','deduction_type','amount','deduction_id','emp_level','user_id')
                    ->where('period_id',$period_id)
                    ->where('user_id',$user->id)
                    ->get()->toArray();

        foreach($installments as $installment){
           
            array_push($tmp_installments,(array)$installment);
        }

        foreach($govloans as $govloan){
            array_push($tmp_govloans,(array)$govloan);
        }
        
        $compensation = $this->model->select('period_id','earnings','retro_pay','deductions','biometric_id','canteen','remarks','cash_advance','canteen_bps','canteen_bpn','canteen_agg','office_account','retro_pay_nbp')
                        ->from('unposted_weekly_compensation')->where('period_id',$period_id)->get()->toArray();
        
        DB::table('payrollregister_posted_weekly')->where('period_id',$period_id)->delete();
        DB::table('posted_weekly_compensation')->where('period_id',$period_id)->delete();

        foreach($result as $line){
            unset($line['line_id']);
            array_push($tmp_array,$line);
        }

        foreach($compensation as $comp)
        {
            array_push($comp_array,$comp);
        }
       
        $flag = DB::table('payrollregister_posted_weekly')->insertOrIgnore($tmp_array);

        $flag2 = DB::table('posted_weekly_compensation')->insertOrIgnore($comp_array);

        $flag3 = DB::table('posted_installments_sg')->insertOrIgnore($tmp_installments);

        $flag4 = DB::table('posted_loans_sg')->insertOrIgnore($tmp_govloans);

        if(!is_object($flag)){
            DB::table('posting_info')->insert([
                'period_id' => $period_id,
                'trans_type' => 'weekly',
                'posted_by' => $user->id,
                'posted_on' => now(),
            ]);

            return array('success'=>'Payroll Period posted successfully.');
            
        }else{
            return array('error'=>'Error on posting.');
        }
    }

    public function getEmployeeWithDTRW($period_id,$emp_level)
    {
        
        $user = Auth::user();
        // COALESCE(weekly_tmp_locations.loc_id,employees.location_id) as location,
        $result = $this->model->select(DB::raw("
                        'weekly' AS emp_level,
                       
                        payroll_period_weekly.id AS period_id,
                        employees.biometric_id,
                        lastname,
                        firstname,
                        middlename,
                        suffixname,
                        basic_salary,
                        date_hired,
                        is_daily,
                        deduct_phic,
                        deduct_sss,
                        pay_type,
                        SUM(late) AS late,
                        SUM(late_eq) AS late_eq,
                        SUM(under_time) AS under_time,
                        SUM(over_time) AS reg_ot,
                        SUM(night_diff) AS reg_nd,
                        SUM(night_diff_ot) AS reg_ndot,
                        SUM(ndays) AS ndays,
                        hdmf_contri,
                        monthly_allowance,
                        daily_allowance,
                        sum(restday_hrs) as rd_hrs,
                        sum(restday_ot) as rd_ot,
                        sum(restday_nd) as rd_nd,
                        sum(restday_ndot) as rd_ndot,

                        sum(reghol_pay) as leghol_count,
                        sum(reghol_hrs) as leghol_hrs,
                        sum(reghol_ot) as leghol_ot,
                        sum(reghol_rd) as leghol_rd,
                        sum(reghol_rdot) as leghol_rdot,
                        sum(reghol_nd) as leghol_nd,
                        sum(reghol_rdnd) as leghol_rdnd,
                        sum(reghol_ndot) as leghol_ndot,
                        sum(reghol_rdndot) as leghol_rdndot,

                        sum(sphol_pay) as sphol_count,
                        sum(sphol_hrs) as sphol_hrs,
                        sum(sphol_ot) as sphol_ot,
                        sum(sphol_rd) as sphol_rd,
                        sum(sphol_rdot) as sphol_rdot,
                        sum(sphol_nd) as sphol_nd,
                        sum(sphol_rdnd) as sphol_rdnd,
                        sum(sphol_ndot) as sphol_ndot,
                        sum(sphol_rdndot) as sphol_rdndot,

                        sum(dblhol_pay) as dblhol_count,
                        sum(dblhol_hrs) as dblhol_hrs,
                        sum(dblhol_ot) as dblhol_ot,
                        sum(dblhol_rd) as dblhol_rd,
                        sum(dblhol_rdot) as dblhol_rdot,
                        sum(dblhol_rdnd) as dblhol_rdnd,
                        sum(dblhol_nd) as dblhol_nd,
                        sum(dblhol_ndot) as dblhol_ndot,
                        sum(dblhol_rdndot) as dblhol_rdndot,
                        retired
                        "))
                    ->from('edtr')
                    ->join('payroll_period_weekly',function($join){
                        $join->whereRaw('edtr.dtr_date between payroll_period_weekly.date_from and payroll_period_weekly.date_to');
                    })
                    ->join('employees','edtr.biometric_id','=','employees.biometric_id')
                   
                    ->where('payroll_period_weekly.id','=',$period_id)
                    ->whereIn('pay_type',[2,3])
                    ->where('exit_status',1)
                    ->where('emp_level',6)
                    // ->whereNotNull('time_in')
                    // ->whereNotNull('time_out')
                    // ->where('time_in','!=','00:00')
                    // ->where('time_out','!=','00:00')
                    // ->where('ndays','>',0)
                    // ->orWhere('reghol_pay','>',0)
                    // ->where('employees.biometric_id','=',897)
                    ->where(function($query){
                        $query->where('ndays','>',0)
                        ->orWhere('reghol_pay','>',0)
                        ->orWhere('over_time','>',0);
                    })
                    ->groupBy(DB::raw('
                                payroll_period_weekly.id,
                                employees.biometric_id,
                                lastname,
                                firstname,
                                middlename,
                                suffixname,
                                basic_salary,
                                is_daily,
                                deduct_phic,
                                deduct_sss,
                                pay_type, 
                                hdmf_contri,
                                monthly_allowance,
                                daily_allowance'));
                    // ->havingRaw('SUM(ndays) > ?', [0]);
                                
            // if($emp_level=='non-confi')
            // {
            //     $result = $result->where('emp_level','>=',5);
            // }
            // else
            // {
            //     $result = $result->where('emp_level','<',5);
            // }
           

        return $result->get();
    }

    public function reInsert($period_id,$employees,$emp_level){
        $user = Auth::user();
        $blank = [];
        
        $this->model->where('period_id',$period_id)
        ->where('user_id',$user->id)
        ->where('emp_level',$emp_level)
        ->delete();

        $info = array(
            'user_id' => $user->id,
            'generated_on' => now()
        );

        foreach($employees as $employee)
        {  

            array_push($blank,array_merge($employee->toColumnArray(),$info));

        }

        $result = DB::table('payrollregister_unposted_weekly')->insertOrIgnore($blank);

        return $result;
    }

    public function getFiledLeaves($biometric_id,$period_id)
    {
        $result = $this->model->select()->from('filed_leaves_vw')->leftJoin('payroll_period_weekly',function($join){
            // $join->whereBetween('leave_date',['payroll_period.date_from','payroll_period.date_to']);
                $join->whereRaw('leave_date between payroll_period_weekly.date_from and payroll_period_weekly.date_to');
        })
        ->where([
            ['biometric_id',$biometric_id],
            ['payroll_period_weekly.id',$period_id]
        ])->get();

        return $result;
    }

    public function getHolidayCounts($biometric_id,$period_id)
    {
        $qry = "SELECT holiday_type FROM holidays INNER JOIN holiday_location ON holidays.id = holiday_id
        INNER JOIN payroll_period_weekly ON holiday_date BETWEEN date_from AND date_to
        INNER JOIN employees ON employees.location_id = holiday_location.location_id
        INNER JOIN holiday_types ON holiday_types.id = holiday_type
        WHERE payroll_period_weekly.id = $period_id
        AND DAYNAME(holiday_date) != 'Sunday'
        AND biometric_id = $biometric_id";

        $result = DB::select($qry);

        return $result;
    }

    public function getDeductions($bio_id,$period)
    {
        $result = $this->model->select()->from('unposted_weekly_compensation')->where('period_id',$period)->where('biometric_id',$bio_id);

        return $result->first();
    }

    public function getHeaders($period)
    {
        if(is_object($period)){
            $period = $period->id;
        }else {
            $period = $period;
        }
        $result = $this->model->select(DB::raw("SUM(reg_ot) AS reg_ot, 
        SUM(reg_ot_amount) AS reg_ot_amount,
        SUM(reg_nd) AS reg_nd,
        SUM(reg_nd_amount) AS reg_nd_amount,
        SUM(reg_ndot) AS reg_ndot,
        SUM(reg_ndot_amount) AS reg_ndot_amount,
        SUM(rd_hrs) AS rd_hrs,
        SUM(rd_hrs_amount) AS rd_hrs_amount,
        SUM(rd_ot) AS rd_ot,
        SUM(rd_ot_amount) AS rd_ot_amount,
        SUM(rd_nd) AS rd_nd,
        SUM(rd_nd_amount) AS rd_nd_amount,
        SUM(rd_ndot) AS rd_ndot,
        SUM(rd_ndot_amount) AS rd_ndot_amount,
        SUM(leghol_count) AS leghol_count,
        SUM(leghol_count_amount) AS leghol_count_amount,
        SUM(leghol_hrs) AS leghol_hrs,
        SUM(leghol_hrs_amount) AS leghol_hrs_amount,
        SUM(leghol_ot) AS leghol_ot,
        SUM(leghol_ot_amount) AS leghol_ot_amount,
        SUM(leghol_nd) AS leghol_nd,
        SUM(leghol_nd_amount) AS leghol_nd_amount,
        SUM(leghol_rd) AS leghol_rd,
        SUM(leghol_rd_amount) AS leghol_rd_amount,
        SUM(leghol_rdot) AS leghol_rdot,
        SUM(leghol_rdot_amount) AS leghol_rdot_amount,
        SUM(leghol_ndot) AS leghol_ndot,
        SUM(leghol_ndot_amount) AS leghol_ndot_amount,
        SUM(leghol_rdnd) AS leghol_rdnd,
        SUM(leghol_rdnd_amount) AS leghol_rdnd_amount,
        SUM(leghol_rdndot) AS leghol_rdndot,
        SUM(leghol_rdndot_amount) AS leghol_rdndot_amount,
        SUM(sphol_count) AS sphol_count,
        SUM(sphol_count_amount) AS sphol_count_amount,
        SUM(sphol_hrs) AS sphol_hrs,
        SUM(sphol_hrs_amount) AS sphol_hrs_amount,
        SUM(sphol_ot) AS sphol_ot,
        SUM(sphol_ot_amount) AS sphol_ot_amount,
        SUM(sphol_nd) AS sphol_nd,
        SUM(sphol_nd_amount) AS sphol_nd_amount,
        SUM(sphol_rd) AS sphol_rd,
        SUM(sphol_rd_amount) AS sphol_rd_amount,
        SUM(sphol_rdot) AS sphol_rdot,
        SUM(sphol_rdot_amount) AS sphol_rdot_amount,
        SUM(sphol_ndot) AS sphol_ndot,
        SUM(sphol_ndot_amount) AS sphol_ndot_amount,
        SUM(sphol_rdnd) AS sphol_rdnd,
        SUM(sphol_rdnd_amount) AS sphol_rdnd_amount,
        SUM(sphol_rdndot) AS sphol_rdndot,
        SUM(sphol_rdndot_amount) AS sphol_rdndot_amount,
        SUM(dblhol_count) AS dblhol_count,
        SUM(dblhol_count_amount) AS dblhol_count_amount,
        SUM(dblhol_hrs) AS dblhol_hrs,
        SUM(dblhol_hrs_amount) AS dblhol_hrs_amount,
        SUM(dblhol_ot) AS dblhol_ot,
        SUM(dblhol_ot_amount) AS dblhol_ot_amount,
        SUM(dblhol_nd) AS dblhol_nd,
        SUM(dblhol_nd_amount) AS dblhol_nd_amount,
        SUM(dblhol_rd) AS dblhol_rd,
        SUM(dblhol_rd_amount) AS dblhol_rd_amount,
        SUM(dblhol_rdot) AS dblhol_rdot,
        SUM(dblhol_rdot_amount) AS dblhol_rdot_amount,
        SUM(dblhol_ndot) AS dblhol_ndot,
        SUM(dblhol_ndot_amount) AS dblhol_ndot_amount,
        SUM(dblhol_rdnd) AS dblhol_rdnd,
        SUM(dblhol_rdnd_amount) AS dblhol_rdnd_amount,
        SUM(dblhol_rdndot) AS dblhol_rdndot,
        SUM(dblhol_rdndot_amount) AS dblhol_rdndot_amount"))
        ->where('period_id',$period);

      
        return $result->first();
    }

    public function getColHeaders()
    {   
        //SELECT var_name,col_label FROM payreg_header;
        $result = $this->model->select('var_name','col_label')->from('payreg_header')->orderBy('sort_no','ASC');
        return $result->get();

    }

    public function getDeductionLabel($period)
    {
       
        $qry = "SELECT DISTINCT deduction_type FROM (
            SELECT * FROM unposted_installments_sg
        ) AS deduction_types where period_id = '".$period->id."';";

        $result = DB::select($qry);
         
        $dedLabel = $this->model->select('id','description')->from('deduction_types')->whereIn('id',collect($result)->pluck('deduction_type'));

        return $dedLabel->get();
    }

    public function getGovLoanLabel($period){
        $qry = "SELECT DISTINCT deduction_type FROM unposted_loans_sg WHERE period_id = ".$period->id;

        $result = DB::select($qry); //SELECT id,loan_code FROM loan_types WHERE id IN ();
        
        $govLabel = $this->model->select('id','description')->from('loan_types')->whereIn('id',collect($result)->pluck('deduction_type'));

        return $govLabel->get();
    }

    public function sil_total($period_id,$posted_status)
    {
        if($posted_status == 'unposted'){
            return DB::table('payrollregister_unposted_weekly')
                ->select(DB::raw("sum(vl_wpay) as vl_wpay"))
                ->where('period_id',$period_id)
                ->first();
        }
        else {
            return DB::table('payrollregister_posted_weekly')
                ->select(DB::raw("sum(vl_wpay) as vl_wpay"))
                ->where('period_id',$period_id)
                ->first();
        }
       
    }
    
    

    public function getEmployees($period) /* Earnings and Deductions here */
    {   

        $locations = DB::table('locations')->get();

        foreach($locations as $location)
        {
            
            $user = Auth::user();
          
            $employees = $this->model->select(DB::raw("employees.biometric_id,COALESCE(department_category.description,dept_code) dept_code,division_id,div_code,job_title_name,employee_names_vw.employee_name as employee_name ,payrollregister_unposted_weekly.*,employees.pay_type,employees.monthly_allowance as mallowance,
            employees.daily_allowance as dallowance,IF(employees.pay_type=1,employees.basic_salary/2,employees.basic_salary) AS basicpay,retired"))
                                    ->from("payrollregister_unposted_weekly")        
                                    ->join("employees",'employees.biometric_id','=','payrollregister_unposted_weekly.biometric_id')
                                    ->join("employee_names_vw",'employee_names_vw.biometric_id','=','payrollregister_unposted_weekly.biometric_id')
                                    ->leftJoin('departments','departments.id','=','employees.dept_id')
                                    ->leftJoin('divisions','divisions.id','=','employees.division_id')
                                    ->leftJoin('job_titles','employees.job_title_id','=','job_titles.id')
                                    ->leftJoin('weekly_tmp_locations',function($join) use ($period){
                                        $join->on('weekly_tmp_locations.biometric_id','=','employees.biometric_id');
                                        $join->where('weekly_tmp_locations.period_id','=',$period);
                                    })
                                    ->leftjoin('department_category','department_category.id','=','dept_category')
                                    ->where([
                                        // ['location_id','=',$location->id],
                                        ['payrollregister_unposted_weekly.period_id','=',$period],
                                        ['user_id','=',$user->id],
                                    
                                    ])
                                    ->whereRaw("COALESCE(weekly_tmp_locations.loc_id,employees.location_id) = $location->id")
                                    // ->orderBy('employees.pay_type','DESC')
                                    ->orderBy('departments.dept_code','DESC')
                                    ->orderBy('job_title_id','ASC')
                                    ->orderBy('employee_names_vw.employee_name','ASC')
                                    ->get();
                                    
            foreach($employees as $employee)
            {   
                $employee->otherEarnings = $this->otherEarnings($employee->biometric_id,$period);
                // $employee->deductions = $this->deductions($employee->biometric_id,$period);
                $employee->gov_deductions = collect(
                    [
                        'SSS Premium' => 0,
                        'SSS WISP' => 0,
                        'PhilHealt Premium' => 0,
                        'PAG IBIG Contri' => 0,
                    ]
                );

                $employee->installments = $this->getDeductionsInstallments($employee->biometric_id,$period);
                $employee->govloans = $this->getGovLoans($employee->biometric_id,$period);
            
            }

            $location->employees = $employees;
        }
                   
        return $locations;
    }

    public function getEmployeesPosted($period) /* Earnings and Deductions here */
    {   

        $locations = DB::table('locations')->get();

        foreach($locations as $location)
        {
            
            $user = Auth::user();
            $employees = $this->model->select(DB::raw("employees.biometric_id,COALESCE(department_category.description,dept_code) dept_code,division_id,div_code,job_title_name,employee_names_vw.employee_name,payrollregister_posted_weekly.*,employees.pay_type,employees.monthly_allowance as mallowance,
            employees.daily_allowance as dallowance,IF(employees.pay_type=1,employees.basic_salary/2,employees.basic_salary) AS basicpay,retired"))
                                    ->from("payrollregister_posted_weekly")        
                                    ->join("employees",'employees.biometric_id','=','payrollregister_posted_weekly.biometric_id')
                                    ->join("employee_names_vw",'employee_names_vw.biometric_id','=','payrollregister_posted_weekly.biometric_id')
                                    ->leftJoin('divisions','divisions.id','=','employees.division_id')
                                    ->leftJoin('departments','departments.id','=','employees.dept_id')
                                    ->leftJoin('job_titles','employees.job_title_id','=','job_titles.id')
                                    ->leftJoin('weekly_tmp_locations',function($join) use ($period){
                                        $join->on('weekly_tmp_locations.biometric_id','=','employees.biometric_id');
                                        $join->where('weekly_tmp_locations.period_id','=',$period);
                                    })
                                    ->leftjoin('department_category','department_category.id','=','dept_category')
                                    ->where([
                                        // ['location_id','=',$location->id],
                                        ['payrollregister_posted_weekly.period_id','=',$period],
                                        // ['user_id','=',$user->id],
                                    
                                    ])
                                    ->whereRaw("COALESCE(weekly_tmp_locations.loc_id,employees.location_id) = $location->id")
                                    ->orderBy('departments.dept_code','DESC')
                                    ->orderBy('job_title_id','ASC')
                                    ->orderBy('employee_names_vw.employee_name','ASC')
                                    ->get();
            foreach($employees as $employee)
            {   
                $employee->otherEarnings = $this->otherEarnings($employee->biometric_id,$period);
                // $employee->deductions = $this->deductions($employee->biometric_id,$period);
                $employee->gov_deductions = collect(
                    [
                        'SSS Premium' => 0,
                        'SSS WISP' => 0,
                        'PhilHealt Premium' => 0,
                        'PAG IBIG Contri' => 0,
                    ]
                );

                $employee->installments = $this->getPostedDeductionsInstallments($employee->biometric_id,$period);
                $employee->govloans = $this->getPostedGovLoans($employee->biometric_id,$period);
            
            }

            $location->employees = $employees;
        }
                   
        return $locations;
    }

    public function getPhilRate(){
        return $this->model->select('rate')->from('philhealth')->first();
    }


    public function getEmployeesV1($period) /* Earnings and Deductions here */
    {   

       
        $user = Auth::user();
        $employees = $this->model->select(DB::raw("employees.biometric_id,dept_code,job_title_name,employee_names_vw.employee_name,payrollregister_unposted_weekly.*,employees.pay_type,employees.monthly_allowance as mallowance,
        employees.daily_allowance as dallowance,IF(employees.pay_type=1,employees.basic_salary/2,employees.basic_salary) AS basicpay"))
                                ->from("payrollregister_unposted_weekly")        
                                ->join("employees",'employees.biometric_id','=','payrollregister_unposted_weekly.biometric_id')
                                ->join("employee_names_vw",'employee_names_vw.biometric_id','=','payrollregister_unposted_weekly.biometric_id')
                                ->leftJoin('departments','departments.id','=','employees.dept_id')
                                ->leftJoin('job_titles','employees.job_title_id','=','job_titles.id')
                                ->where([
                                    
                                    ['payrollregister_unposted_weekly.period_id','=',$period],
                                    ['user_id','=',$user->id],
                                
                                ])->orderBy('employees.pay_type','DESC')->orderBy('employee_names_vw.employee_name','ASC')->get();
        foreach($employees as $employee)
        {   
            $employee->otherEarnings = $this->otherEarnings($employee->biometric_id,$period);
            $employee->gov_deductions = collect(
                [
                    'SSS Premium' => 0,
                    'SSS WISP' => 0,
                    'PhilHealt Premium' => 0,
                    'PAG IBIG Contri' => 0,
                ]
            );

            $employee->installments = $this->getDeductionsInstallments($employee->biometric_id,$period);
            $employee->govloans = $this->getGovLoans($employee->biometric_id,$period);

        }

        return $employees;

    }

    public function otherEarnings($biometric_id,$period_id)
    {

        $earning_array = [
            'earnings' => 0,
            'retro_pay' => 0,
            'retro_pay_nbp' => 0,
            'deductions' => 0,
            'canteen' => 0,
            'cash_advance' => 0,
            'office_account' => 0,
            

        ];

        $earnings = DB::table('unposted_weekly_compensation')->select('earnings','retro_pay','deductions','canteen','cash_advance','office_account','retro_pay_nbp')
        ->where('period_id','=',$period_id)
        ->where('biometric_id','=',$biometric_id)
        ->first();

        $earning_array = [
            'cash_advance' => ($earnings!=null) ? $earnings->cash_advance : 0,
            'earnings' => ($earnings!=null) ? $earnings->earnings : 0,
            'retro_pay' => ($earnings!=null) ? $earnings->retro_pay : 0,
            'retro_pay_nbp' => ($earnings!=null) ? $earnings->retro_pay_nbp : 0,
            'deductions' => ($earnings!=null) ? $earnings->deductions : 0,
            'canteen' => ($earnings!=null) ? $earnings->canteen : 0,
            'office_account' => ($earnings!=null) ? $earnings->office_account : 0,
        ];
        
        return $earning_array;
       
    }

    // public function deductions($biometric_id,$period_id)
    // {
    //     $earning_array = [
    //         'deductions' => 0,
    //         'canteen' => 0,

    //     ];

    //     $earnings = DB::table('unposted_weekly_compensation')->select('earnings','retro_pay')
    //     ->where('period_id','=',$period_id)
    //     ->where('biometric_id','=',$biometric_id)
    //     ->first();

    //     $earning_array = [
    //         'earnings' => ($earnings!=null) ? $earnings->earnings : 0,
    //         'retro_pay' => ($earnings!=null) ? $earnings->retro_pay : 0,
    //     ];
        
    //     return $earning_array;
    // }

    public function weeklyEmployeeNoPayroll($period_id)
    {
        $empInPayroll = $this->model->select('biometric_id')->from('payrollregister_unposted_weekly')->where('period_id',$period_id);

        $result = $this->model->select('employees.biometric_id','employee_name','div_code','dept_code','job_title_name')
                                ->from('employees')
                                ->join('employee_names_vw','employees.biometric_id','=','employee_names_vw.biometric_id')
                                ->leftJoin('departments','departments.id','=','employees.dept_id')
                                ->leftJoin('divisions','divisions.id','=','employees.division_id')
                                ->leftJoin('job_titles','job_titles.id','=','employees.job_title_id')
                                ->whereNotIn('employees.biometric_id',$empInPayroll)
                                ->where('employees.exit_status',1)
                                ->where('employees.pay_type','=',3)
                                ->orderBy('employee_name','asc'); 
        return $result->get();
    }   

    public function runGovtLoansSG($period,$biometric_ids,$user_id,$emp_level){

        DB::table('unposted_loans_sg')->where('period_id',$period->id)->where('user_id',$user_id)->where('emp_level',$emp_level)->delete();
        $tmp_loan = [];

        $loans = DB::table('deduction_gov_loans_sg')->select(DB::raw("deduction_gov_loans_sg.id,
                                                deduction_gov_loans_sg.biometric_id,
                                                deduction_gov_loans_sg.deduction_type,
                                                SUM(IFNULL(posted_loans_sg.amount,0)) AS paid,
                                                total_amount-SUM(IFNULL(posted_loans_sg.amount,0)) AS balance,
                                                IF(total_amount-SUM(IFNULL(posted_loans_sg.amount,0))<ammortization,total_amount-SUM(IFNULL(posted_loans_sg.amount,0)),ammortization) AS ammortization"))
            ->leftJoin('posted_loans_sg','deduction_gov_loans_sg.id','=','posted_loans_sg.deduction_id')
            ->join('loan_types','loan_types.id','=','deduction_gov_loans_sg.deduction_type')
            ->whereRaw("is_stopped = 'N'")
            ->whereIn('loan_types.sched',[$period->cut_off,3])
            // ->whereIn('loan_types.sched',[1,3])
            ->where('deduction_gov_loans_sg.period_id','<=',$period->id)
            ->whereIn('deduction_gov_loans_sg.biometric_id',$biometric_ids)
            ->groupBy(DB::raw("id,deduction_gov_loans_sg.biometric_id,deduction_gov_loans_sg.deduction_type"))
            ->havingRaw('balance>0')
            ->get();
        
        foreach($loans as $loan)
        {
            $tmp = [
                'period_id' => $period->id,
                'biometric_id' => $loan->biometric_id,
                'deduction_type' => $loan->deduction_type,
                'amount' => $loan->ammortization,
                'deduction_id' => $loan->id,
                'emp_level' => $emp_level,
                'user_id' => $user_id
            ];

            array_push($tmp_loan,$tmp);
        }

        DB::table('unposted_loans_sg')->insertOrIgnore($tmp_loan);


    }

    public function runInstallments($period,$biometric_ids,$user_id,$emp_level)
    {
        //dd($period->id)

        DB::table('unposted_installments_sg')->where('period_id',$period->id)->where('user_id',$user_id)->where('emp_level',$emp_level)->delete();
        $tmp_loan = [];
        $loans = $this->model->select(DB::raw("deduction_installments_sg.id,
                                                deduction_installments_sg.biometric_id,
                                                deduction_installments_sg.deduction_type,
                                                SUM(IFNULL(posted_installments_sg.amount,0)) AS paid,
                                                total_amount-SUM(IFNULL(posted_installments_sg.amount,0)) AS balance,
                                                IF(total_amount-SUM(IFNULL(posted_installments_sg.amount,0))<ammortization,total_amount-SUM(IFNULL(posted_installments_sg.amount,0)),ammortization) AS ammortization"))
                            ->from("deduction_installments_sg")
                            ->leftJoin('posted_installments_sg','deduction_installments_sg.id','=','posted_installments_sg.deduction_id')
                            ->join('deduction_types','deduction_types.id','=','deduction_installments_sg.deduction_type')
                            ->whereRaw("is_stopped = 'N'")
                            ->where('deduction_installments_sg.period_id','<=',$period->id)
                            ->whereIn('deduction_installments_sg.biometric_id',$biometric_ids)
                            ->whereIn('deduction_types.deduction_sched',[$period->cut_off,3])
                            ->whereIn('deduction_installments_sg.biometric_id',$biometric_ids)
                            ->groupBy(DB::raw("id,deduction_installments_sg.biometric_id,deduction_installments_sg.deduction_type")) 
                            ->havingRaw('balance>0')
                            ->get();
        
        foreach($loans as $loan)
        {
            $tmp = [
                'period_id' => $period->id,
                'biometric_id' => $loan->biometric_id,
                'deduction_type' => $loan->deduction_type,
                'amount' => $loan->ammortization,
                'deduction_id' => $loan->id,
                'emp_level' => $emp_level,
                'user_id' => $user_id
            ];

            array_push($tmp_loan,$tmp);
        }

        DB::table('unposted_installments_sg')->insertOrIgnore($tmp_loan);

    }

    public function getDeductionsInstallments($biometric_id,$period_id)
    {   
        $ded_array = [];

        //$onetime = DB::table("unposted_onetime_deductions")->select('deduction_type','amount')->where('user_id','=',Auth::user()->id)->where([['biometric_id','=',$biometric_id],['period_id','=',$period_id]]);
        //$fixed = DB::table("unposted_fixed_deductions")->select('deduction_type','amount')->where('user_id','=',Auth::user()->id)->where([['biometric_id','=',$biometric_id],['period_id','=',$period_id]]);
        $install = DB::table("unposted_installments_sg")
                ->select('deduction_type','amount')
                ->where('user_id','=',Auth::user()->id)
                ->where([['biometric_id','=',$biometric_id],['period_id','=',$period_id]]);

        $deductions = DB::table('deduction_types')
                        ->select('description','deduction_type','amount')
                        ->joinSub($install,'deductions',function($join){
                            $join->on('deductions.deduction_type','=','deduction_types.id');
                        })->orderBy('deduction_type')->get();

        //return $deductions;
        foreach($deductions as $deduction){
            //$ded_array[$deduction->deduction_type] 
            if(array_key_exists($deduction->deduction_type,$ded_array)){
                $ded_array[$deduction->deduction_type] += $deduction->amount;
            }else{
                $ded_array[$deduction->deduction_type] = 0;
                $ded_array[$deduction->deduction_type] += $deduction->amount;
            }
        }

        return $ded_array;

        
    }

    public function getPostedDeductionsInstallments($biometric_id,$period_id)
    {   
        $ded_array = [];

        //$onetime = DB::table("unposted_onetime_deductions")->select('deduction_type','amount')->where('user_id','=',Auth::user()->id)->where([['biometric_id','=',$biometric_id],['period_id','=',$period_id]]);
        //$fixed = DB::table("unposted_fixed_deductions")->select('deduction_type','amount')->where('user_id','=',Auth::user()->id)->where([['biometric_id','=',$biometric_id],['period_id','=',$period_id]]);
        $install = DB::table("posted_installments_sg")
                ->select('deduction_type','amount')
                // ->where('user_id','=',Auth::user()->id)
                ->where([['biometric_id','=',$biometric_id],['period_id','=',$period_id]]);

        $deductions = DB::table('deduction_types')
                        ->select('description','deduction_type','amount')
                        ->joinSub($install,'deductions',function($join){
                            $join->on('deductions.deduction_type','=','deduction_types.id');
                        })->orderBy('deduction_type')->get();

        //return $deductions;
        foreach($deductions as $deduction){
            //$ded_array[$deduction->deduction_type] 
            if(array_key_exists($deduction->deduction_type,$ded_array)){
                $ded_array[$deduction->deduction_type] += $deduction->amount;
            }else{
                $ded_array[$deduction->deduction_type] = 0;
                $ded_array[$deduction->deduction_type] += $deduction->amount;
            }
        }

        return $ded_array;
        
    }

    public function getGovLoans($biometric_id,$period_id)
    {
        /*
        SELECT description,amount FROM unposted_loans INNER JOIN loan_types ON deduction_type = loan_types.id
        WHERE period_id = 1 AND biometric_id = 847
        */
        $govLoan = [];
        $loan = DB::table('unposted_loans_sg')->select('id','description','amount')
        ->join('loan_types','deduction_type','=','loan_types.id')
        ->where([['biometric_id','=',$biometric_id],['period_id','=',$period_id]])
        ->where('user_id','=',Auth::user()->id)
        ->orderBy('deduction_type')->get();

        foreach($loan as $l)
        {
            if(array_key_exists($l->id,$govLoan)){
                $govLoan[$l->id] += $l->amount;
            }else{
                $govLoan[$l->id] = 0;
                $govLoan[$l->id] += $l->amount;
            }
        }
       
        return $govLoan;
        
        //return $loan;
    }

    public function getPostedGovLoans($biometric_id,$period_id)
    {
        /*
        SELECT description,amount FROM unposted_loans INNER JOIN loan_types ON deduction_type = loan_types.id
        WHERE period_id = 1 AND biometric_id = 847
        */
        $govLoan = [];
        $loan = DB::table('posted_loans_sg')->select('id','description','amount')
        ->join('loan_types','deduction_type','=','loan_types.id')
        ->where([['biometric_id','=',$biometric_id],['period_id','=',$period_id]])
        // ->where('user_id','=',Auth::user()->id)
        ->orderBy('deduction_type')->get();

        foreach($loan as $l)
        {
            if(array_key_exists($l->id,$govLoan)){
                $govLoan[$l->id] += $l->amount;
            }else{
                $govLoan[$l->id] = 0;
                $govLoan[$l->id] += $l->amount;
            }
        }
       
        return $govLoan;
        
        //return $loan;
    }

}

/*





SELECT DISTINCT departments.id,dept_name FROM employees 
INNER JOIN departments ON departments.id = employees.dept_id
WHERE exit_status = 1 AND pay_type = 3 AND employees.division_id = 1 
ORDER BY dept_id; 


SELECT DISTINCT division_id,div_name FROM employees 
INNER JOIN divisions ON divisions.id = employees.division_id
WHERE exit_status = 1 AND pay_type = 3 ORDER BY division_id; 


  +"biometric_id": "491"
  +"basic_salary": "435.00"
  +"n_days": "6"
  +"n_ot": "31.00"
  +"employee_name": "Barangan, Bombette"
  +"earnings": "0.00"
  +"deductions": "0.00"
  */