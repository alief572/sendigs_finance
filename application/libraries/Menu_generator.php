<?php defined('BASEPATH') || exit('No direct script access allowed');

class Menu_generator
{
	protected $ci;
	protected $x; //Db Prefix
	protected $uri; //Current uri string
	protected $user_id;
	protected $is_admin;

	public function __construct(){
		$this->ci =& get_instance();

		$this->x = $this->ci->db->dbprefix;
		$this->uri = '/'.$this->ci->uri->uri_string().'/';

		$this->ci->load->helper('app');
		//$this->ci->load->model('menus/users_model');
		$this->ci->load->library('users/auth');
		$this->user_id 	= $this->ci->auth->user_id();
		$this->is_admin = $this->ci->auth->is_admin();
	}

	protected $all_links; // link semua menu aktif, di-cache per request

	/** Link aktif bila ada di URL, kecuali menu mana pun (beda parent pun) dengan link lebih panjang juga cocok
	 *  (mis. pengajuan_rutin vs pengajuan_rutin/app_list, follow_up_piutang vs follow_up_piutang/plan_bayar). */
	protected function link_active($link)
	{
		if(strpos($this->uri, '/'.$link.'/')===FALSE)
		{
			return FALSE;
		}
		if($this->all_links === NULL)
		{
			$this->all_links = array();
			foreach ($this->ci->db->select('link')->from("{$this->x}menus")->where('status',1)->get()->result() as $m) {
				$this->all_links[] = (string) $m->link;
			}
		}
		foreach ($this->all_links as $l) {
			if(strlen($l) > strlen($link) && strpos($this->uri, '/'.$l.'/')!==FALSE)
			{
				return FALSE;
			}
		}
		return TRUE;
	}

	public function build_menus($type=1)
	{
		$auth = $this->get_auth_permission($this->user_id);
		if(!$auth)
		{
			$auth = array(NULL);
		}

		if($type==1)
		{
			$menu = $this->ci->db->select("t1.*")
							->from("{$this->x}menus as t1")
							->join("{$this->x}menus as t2","t1.id = t2.parent_id","left")
							//->join("{$this->x}menus as t3","t2.id = t3.parent_id","left")
							->where("t1.parent_id",0)
							->where("t1.group_menu",$type)
							->where("t1.status",1)
							->group_by("t1.id")
							->order_by("t1.order","ASC")
							->get()
							->result();

			$html = "<ul class='sidebar-menu'>
							<li class='header'></li>
	                        <li class='".check_class('dashboard', TRUE)."'>
	                            <a href='".site_url()."'>
	                                <i class='fa fa-dashboard'></i> 
									<span>Dashboard</span>
									
	                            </a>
								
	                        </li>"
			;

			if(is_array($menu) && count($menu))
			{
				$current_username = strtolower($this->ci->auth->user_name());
				$allowed_approval_users = ['admin', 'finance', 'imanuel'];
				$is_approval_user = ($this->is_admin || in_array($current_username, $allowed_approval_users) || in_array($this->user_id, [7, 96, 203]));

				foreach ($menu as $rw) {
					$id 		= $rw->id;
					$title 		= $rw->title;
					$clean_title = strtolower(trim($title));

					// Batasi menu utama "Approval" dan "Approval PR" hanya untuk Admin, finance, dan Imanuel
					if (in_array($clean_title, ['approval', 'approval pr']) || in_array($id, [295, 322])) {
						if (!$is_approval_user) {
							continue;
						}
					}

					$titleID 	= strtolower(str_replace(' ','',$rw->title)).$id;
					$link 		= $rw->link;
					$icon 		= $rw->icon;
					$target 	= $rw->target;
					$submenu = $this->ci->db->select("t1.*")
					->from("{$this->x}menus as t1")
					->where("t1.parent_id",$id)
					->where("t1.group_menu",$type)
					->where("t1.status",1);
					if(!$this->is_admin)
					{
						$submenu = $submenu->where_in("t1.permission_id", $auth);
					}
					$submenu = $submenu->group_by("t1.id")
					->group_by("t1.id")
					->order_by("t1.order","ASC")
					->get()
					->result();
					//Jump to end_for point
					if(count($submenu) == 0)
					{
						if($link !="#")
						{
							if(!in_array($rw->permission_id, $auth) && $this->is_admin == FALSE)
							{
								goto end_for;
							}
							$active = "";
							if($this->link_active($link))
							{
								$active = "active";
							}
							$html .= "<li class='{$active}'><a href='".($link == '#' ? '#' : site_url($link))."' ".($target == '_blank' ? "target='_blank'" : "")."><i class='{$icon}'></i> <span>".ucwords($title)."</span></a></li>";
						}
						goto end_for;
					}

					$active = "";
					foreach ($submenu as $sub) {
						if($this->link_active($sub->link))
						{
							$active = "active";
							break;
						}
					}
					$html .= "
            			  <li class='treeview ".$titleID."head {$active}'>
                      <a href='#'>
                        <i class='".$icon."'></i>
                        <span>".ucwords($title)."</span>
                        <span class='pull-right-container'>
						            	<i class='fa fa-angle-left pull-right'></i>
						          	</span>
                      </a>
                      <ul class='treeview-menu'>"
					;

					//Make Sub Menu
					foreach ($submenu as $sub) {
						$subid 		= $sub->id;
						$subtitle 	= $sub->title;
						$sublink 	= $sub->link;
						$subicon 	= $sub->icon;
						$subtarget 	= $sub->target;
						$subtarget = "";
						if($subtarget == '_blank')
						{
							$subtarget = "target='_blank'";
						}

						$submenusub = $this->ci->db->select("t1.*")
						->from("{$this->x}menus as t1")
						->where("t1.parent_id",$subid)
						->where("t1.group_menu",$type)
						->where("t1.status",1);
						if(!$this->is_admin)
						{
							$submenusub = $submenusub->where_in("t1.permission_id", $auth);
						}
						$submenusub = $submenusub->group_by("t1.id")
						->group_by("t1.id")
						->order_by("t1.order","ASC")
						->get()
						->result();
						//Jump to end_for point
						if(count($submenusub) == 0)
						{
							if($sublink !="#")
							{
								if(!in_array($sub->permission_id, $auth) && $this->is_admin == FALSE)
								{
									goto end_for_sub;
								}
								$active = "";
								if($this->link_active($sublink))
								{
									$active = "active";
								}
								$html .= "
								<li class='".$titleID." ".$active."'>
									<a href='".($sublink == '#' ? '#' : site_url($sublink))."'"." ".$subtarget.">
										<i class='".$subicon."'></i>".ucwords($subtitle).$this->badge($sublink)."
									</a>
								</li>";
							}
							goto end_for_sub;
						}
						$active = "";
						foreach ($submenusub as $subsub) {
							if($this->link_active($subsub->link))
							{
								$active = "active";
								break;
							}
						}
						$html .= "
	            			  <li class='treeview ".$titleID." {$active}'>
	                      <a href='#'>
	                        <i class='".$subicon."'></i>".ucwords($subtitle)."
	                        <span class='pull-right-container'>
							            	<i class='fa fa-angle-left pull-right'></i>
							          	</span>
	                      </a>
	                      <ul class='treeview-menu'>"
						;
						//Make Sub Menu
						foreach ($submenusub as $subsub) {
							$subidsub 		= $subsub->id;
							$subtitlesub 	= $subsub->title;
							$sublinksub 	= $subsub->link;
							$subiconsub 	= $subsub->icon;
							$subtargetsub 	= $subsub->target;
							$subtargetsub = "";
							if($subtargetsub == '_blank')
							{
								$subtargetsub = "target='_blank'";
							}
							//Check current link
							if($this->link_active($sublinksub))
							{
								$active = "active";
							}
							else
							{
								$active="";
							}
							$html .= "
							<li class='".$titleID." ".$active."'>
								<a href='".($sublinksub == '#' ? '#' : site_url($sublinksub))."'"." ".$subtargetsub.">
									<i class='".$subiconsub."'></i>".ucwords($subtitlesub)."
								</a>
							</li>";
						}

						$html .="
							</ul>
						</li>";
						end_for_sub:
					}
					$html .="
						</ul>
					</li>";

					//Jump Point
					end_for:
						//END FOREACH MENU
					}
					$html .="
					</ul>";
			}
		}else{
			//other menu
		}

		return $html;
	}

	public function build_menus_OLD($type=1)
	{
		$auth = $this->get_auth_permission($this->user_id);
		if(!$auth)
		{
			$auth = array(NULL);
		}

		if($type==1)
		{
			$menu = $this->ci->db->select("t1.*")
							->from("{$this->x}menus as t1")
							->join("{$this->x}menus as t2","t1.id = t2.parent_id","left")
							//->join("{$this->x}menus as t3","t2.id = t3.parent_id","left")
							->where("t1.parent_id",0)
							->where("t1.group_menu",$type)
							->where("t1.status",1)
							->group_by("t1.id")
							->order_by("t1.order","ASC")
							->get()
							->result();

			$html = "<ul class='sidebar-menu'>
							<li class='header'></li>
	                        <li class='".check_class('dashboard', TRUE)."'>
	                            <a href='".site_url()."'>
	                                <i class='fa fa-dashboard'></i> <span>Dashboard</span>
	                            </a>
	                        </li>"
			;

			if(is_array($menu) && count($menu))
			{
				$current_username = strtolower($this->ci->auth->user_name());
				$allowed_approval_users = ['admin', 'finance', 'imanuel'];
				$is_approval_user = ($this->is_admin || in_array($current_username, $allowed_approval_users) || in_array($this->user_id, [7, 96, 203]));

				foreach ($menu as $rw) {
					$id 		= $rw->id;
					$title 		= $rw->title;
					$clean_title = strtolower(trim($title));

					// Batasi menu utama "Approval" dan "Approval PR" hanya untuk Admin, finance, dan Imanuel
					if (in_array($clean_title, ['approval', 'approval pr']) || in_array($id, [295, 322])) {
						if (!$is_approval_user) {
							continue;
						}
					}

					$link 		= $rw->link;
					$icon 		= $rw->icon;
					$target 	= $rw->target;
					$submenu = $this->ci->db->select("t1.*")
					->from("{$this->x}menus as t1")
					->where("t1.parent_id",$id)
					->where("t1.group_menu",$type)
					->where("t1.status",1);
					if(!$this->is_admin)
					{
						$submenu = $submenu->where_in("t1.permission_id", $auth);
					}
					$submenu = $submenu->group_by("t1.id")
					->group_by("t1.id")
					->order_by("t1.order","ASC")
					->get()
					->result();
					//Jump to end_for point
					if(count($submenu) == 0)
					{
						if($link !="#")
						{
							if(!in_array($rw->permission_id, $auth) && $this->is_admin == FALSE)
							{
								goto end_for;
							}
							$active = "";
							if(strpos($this->uri, '/'.$link.'/')!==FALSE)
							{
								$active = "active";
							}
							$html .= "<li class='{$active}'><a href='".($link == '#' ? '#' : site_url($link))."' ".($target == '_blank' ? "target='_blank'" : "")."><i class='{$icon}'></i> <span>".ucwords($title)."</span></a></li>";
						}
						goto end_for;
					}
					$active = "";
					foreach ($submenu as $sub) {
						if(strpos($this->uri, '/'.$sub->link.'/')!==FALSE)
						{
							$active = "active";
							break;
						}
					}
					$html .= "
            			  <li class='treeview {$active}'>
                      <a href='#'>
                        <i class='".$icon."'></i>
                        <span>".ucwords($title)."</span>
                        <span class='pull-right-container'>
						            	<i class='fa fa-angle-left pull-right'></i>
						          	</span>
                      </a>
                      <ul class='treeview-menu'>"
					;

					//Make Sub Menu
					foreach ($submenu as $sub) {
						$subid 		= $sub->id;
						$subtitle 	= $sub->title;
						$sublink 	= $sub->link;
						$subicon 	= $sub->icon;
						$subtarget 	= $sub->target;
						$subtarget = "";
						if($subtarget == '_blank')
						{
							$subtarget = "target='_blank'";
						}


						//Check current link
						if(strpos($this->uri, '/'.$sublink.'/')!==FALSE)
						{
							$active = "active";
						}
						else
						{
							$active="";
						}
						$html .= "
						<li class='".$active."'>
							<a href='".($sublink == '#' ? '#' : site_url($sublink))."'"." ".$subtarget.">
								<i class='".$subicon."'></i>".ucwords($subtitle)."
							</a>
						</li>";
					}
					$html .="
						</ul>
					</li>";

					//Jump Point
					end_for:
						//END FOREACH MENU
					}
					$html .="
					</ul>";
/*=================================================================================================================
===================================================================================================================
===================================================================================================================
*/
			}
		}else{
			//other menu
		}

		return $html;
	}

	protected function get_auth_permission($user_id = 0)
    {
        $role_permissions = $this->ci->users_model->select("permissions.id_permission")
                                            ->join("user_groups","users.id_user = user_groups.id_user")
                                            ->join("group_permissions","user_groups.id_group = group_permissions.id_group")
                                            ->join("permissions","group_permissions.id_permission = permissions.id_permission")
                                            ->where("users.id_user", $user_id)
                                            ->find_all();

        $user_permissions = $this->ci->users_model->select("permissions.id_permission")
                                            ->join("user_permissions","users.id_user = user_permissions.id_user")
                                            ->join("permissions","user_permissions.id_permission = permissions.id_permission")
                                            ->where("users.id_user", $user_id)
                                            ->find_all();

        $merge = array();
        if($role_permissions){
            foreach ($role_permissions as $key => $rp) {
                if(!in_array($rp->id_permission, $merge)){
                    $merge[] = $rp->id_permission;
                }
            }
        }

        if($user_permissions){
            foreach ($user_permissions as $key => $up) {
                if(!in_array($up->id_permission, $merge)){
                    $merge[] = $up->id_permission;
                }
            }
        }

        return $merge;
    }

	/** Jumlah pekerjaan menunggu di samping nama menu (Penghapusan Piutang: Perlu Revisi; Approval: Menunggu). */
	private function badge($link)
	{
		$status = array('penghapusan_piutang' => 'REVISI', 'penghapusan_piutang/approval' => 'PENDING');
		if (!isset($status[$link]) || !$this->ci->db->table_exists('tr_penghapusan_piutang')) {
			return '';
		}
		$n = $this->ci->db->where('status', $status[$link])->count_all_results('tr_penghapusan_piutang');
		return $n ? " <span class='label label-warning pull-right'>" . (int) $n . "</span>" : '';
	}
}
