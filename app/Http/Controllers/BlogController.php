<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Auth;
use App\DateTimeEx;
use App\Entry;
use App\Photo;
use App\Event;
use DB;
use Cookie;

define('PREFIX', 'blogs');
define('LOG_MODEL', 'blogs');
define('TITLE', 'Blogs');

class BlogController extends Controller
{
	protected $prefix = 'blogs';

    public function addpost(Request $request, $id)
    {
		$idsave = $id;
		$id = intval($id);
		
		if (!$this->isAdmin())
			return redirect('/');
		
		$record = Entry::select()
			->where('site_id', SITE_ID)
			->where('deleted_flag', 0)
			->where('id', $id)
			->where('type_flag', ENTRY_TYPE_BLOG)
			->first();
			
		if (!isset($record))
		{
			$msg = 'Add Post: Blog Not Found For ID: ' . $idsave;
			Event::logError(LOG_MODEL_BLOGS, LOG_ACTION_ADD, /* title = */ $msg, null, /* record_id = */ $id);
			
			$request->session()->flash('message.level', 'danger');
			$request->session()->flash('message.content', $msg);
			
            return redirect('/blogs/indexadmin');
		}
	
		$vdata = $this->getViewData([
			'title' => $record->title,
			'type_flag' => ENTRY_TYPE_BLOG_ENTRY,
			'parent_id' => $record->id,
			'dates' => Controller::getDateControlDates(),
			'filter' => Controller::getFilter($request, /* today = */ true),
			'location' => Cookie::get('blogEntryLocation'),
		]);
		
		return view('entries.add', $vdata);							
	}
	
    public function index()
    {		
		$records = Entry::getBlogIndex();
		
		$this->saveVisitor(LOG_MODEL, LOG_PAGE_INDEX);

		$vdata = $this->getViewData([
			'records' => $records,
			'redirect' => '/' . $this->prefix . '/index',
			'page_title' => 'List of Blogs',
			'placeholder' => 'img/theme1/' . PHOTOS_PLACEHOLDER_PREFIX . $this->domainName . '.jpg',
		]);

    	return view($this->prefix . '.index', $vdata);
    }

    public function indexadmin()
    {		
		if (!$this->isAdmin())
             return redirect('/');
		
		$records = Entry::getEntriesByType(ENTRY_TYPE_BLOG, /* approved = */ false);

		$vdata = $this->getViewData([
			'records' => $records,
			'redirect' => '/' . $this->prefix . '/indexadmin'
		]);
		
    	return view($this->prefix . '.indexadmin', $vdata);
    }
	
    public function show(Request $request, $id, $all = null)
    {
		$id = intval($id);
		
		$this->saveVisitor(LOG_MODEL, LOG_PAGE_SHOW, $id);

		try
		{		
			// get the blog
			if ($this->isAdmin())
			{
				// show all
				$record = Entry::select()
					->where('site_id', SITE_ID)
					->where('deleted_flag', 0)
					->where('id', $id)
					->where('type_flag', ENTRY_TYPE_BLOG)
					->first();
			}
			else
			{			
				// only show published / approved
				$record = Entry::select()
					->where('site_id', SITE_ID)
					->where('deleted_flag', 0)
					->where('published_flag', 1)
					->where('approved_flag', 1)
					->where('id', $id)
					->where('type_flag', ENTRY_TYPE_BLOG)
					->first();
			}
			
			if (!isset($record))
			{
				$msg = "Error Viewing Blog ID: $id, record not found";
			
				Event::logError(LOG_MODEL_BLOGS, LOG_ACTION_VIEW, $msg);
					
				$request->session()->flash('message.level', 'danger');
				$request->session()->flash('message.content', $msg);
				
				return redirect('/error');
			}				

			// get the blog posts
			$records = Entry::select()
				->where('site_id', SITE_ID)
				->where('deleted_flag', 0)
				->where('parent_id', $id)
				->where('type_flag', ENTRY_TYPE_BLOG_ENTRY)
				->orderByRaw('display_date DESC')
				->get();
				
			$places = array(); 
			$placeDates = array();
			$place = null;
			$exists = false;
			$key = null;
			foreach($records as $entry)
			{		
				if (isset($entry->location) && !empty($entry->location))
				{
					//
					// count the days in each location
					//
					$p = $entry->location;
					if (array_key_exists($p, $places))
					{
						// already exists bump up the count
						$places[$p]++;
					}
					else
					{
						// add the place
						$places[$p] = 1;
					}
					
					//
					// put together the date ranges for each location
					//
					$dt = strtotime($entry->display_date);
					$d = date("M d, Y", $dt);
					if ($place != $p) // starting new place in the sequences but may already exist in the array
					{
						$place = $p;
						$key = $place . $d; // have to include the date so we don't overwrite previous trip date ranges
						$placeDates[$key]['place'] = $place;
						$placeDates[$key]['startDate'] = $dt;
						$placeDates[$key]['endDate'] = $dt;
						$placeDates[$key]['days'] = 1;
					}
					else
					{
						// update the start date
						$placeDates[$key]['startDate'] = $dt;
						$placeDates[$key]['days']++;
					}
					
					$dates = DateTimeEx::formatDateRange($placeDates[$key]['startDate'], $placeDates[$key]['endDate']);
					
					$days = ($placeDates[$key]['days'] > 1) ? 'days' : 'day';
				
					$placeDates[$key]['display'] = $place 
						. ' (' 
						. $dates
						. ', '
						. $placeDates[$key]['days'] 
						. ' ' . $days
						. ')'
						;	
				}
			}
			//dd($placeDates);
				
			// get the blog photos
			$photos = Photo::select()
				->where('site_id', SITE_ID)
				->where('deleted_flag', '<>', 1)
				->where('parent_id', '=', $record->id)
				->orderByRaw('created_at ASC')
				->get();		
				
			return view($this->prefix . '.view', $this->getViewData([
				'record' => $record, 
				'records' => $records, 
				'photos' => $photos,
				'all' => $all,
				'page_title' => 'Blog - ' . $record->title,
				'places' => $places,
				'placeDates' => $placeDates,
			]));				
		}
		catch (\Exception $e) 
		{
			$msg = 'Error Viewing Blog ID ' . $id;
			Event::logException(LOG_MODEL_BLOGS, LOG_ACTION_VIEW, $msg, null, $e->getMessage());
				
			$request->session()->flash('message.level', 'danger');
			$request->session()->flash('message.content', $msg . ': ' . $e->getMessage());		
			
			return redirect('/error');			
		}								
	}

    public function export(Request $request, $id)
    {
		$id = intval($id);
		
		try
		{
			// get the blog
			$record = Entry::select()
				->where('site_id', SITE_ID)
				->where('deleted_flag', 0)
				->where('id', $id)
				->where('type_flag', ENTRY_TYPE_BLOG)
				->first();
				
			if (!isset($record))
			{
				$msg = "Error Viewing Blog ID: $id, record not found";
			
				Event::logError(LOG_MODEL_BLOGS, LOG_ACTION_VIEW, $msg);
					
				$request->session()->flash('message.level', 'danger');
				$request->session()->flash('message.content', $msg);
				
				return redirect('/error');
			}				

			// get the blog posts
			$records = Entry::select()
				->where('site_id', SITE_ID)
				->where('deleted_flag', 0)
				->where('parent_id', $id)
				->where('type_flag', ENTRY_TYPE_BLOG_ENTRY)
				->orderByRaw('display_date')
				->get();
					
			$vdata = $this->getViewData([
				'parms' => [
					'record' => $record, 
					'records' => $records,
				]
			]);
				
			return view($this->prefix . '.export', $vdata);				
		}
		catch (\Exception $e) 
		{
			$msg = 'Error Viewing Blog ID ' . $id;
			Event::logException(LOG_MODEL_BLOGS, LOG_ACTION_VIEW, $msg, null, $e->getMessage());
				
			$request->session()->flash('message.level', 'danger');
			$request->session()->flash('message.content', $msg . ': ' . $e->getMessage());		
			
			return redirect('/error');			
		}
	}
		
    public function view(Request $request, $id)
    {
		$id = intval($id);
		
		$this->saveVisitor(LOG_MODEL, LOG_PAGE_VIEW, $id);

		try
		{
			// get the blog
			$record = Entry::select()
				->where('site_id', SITE_ID)
				->where('deleted_flag', 0)
				->where('id', $id)
				->where('type_flag', ENTRY_TYPE_BLOG)
				->first();
				
			if (!isset($record))
			{
				$msg = "Error Viewing Blog ID: $id, record not found";
			
				Event::logError(LOG_MODEL_BLOGS, LOG_ACTION_VIEW, $msg);
					
				$request->session()->flash('message.level', 'danger');
				$request->session()->flash('message.content', $msg);
				
				return redirect('/error');
			}				

			// get the blog posts
			$records = Entry::select()
				->where('site_id', SITE_ID)
				->where('deleted_flag', 0)
				->where('parent_id', $id)
				->where('type_flag', ENTRY_TYPE_BLOG_ENTRY)
				->orderByRaw('display_date DESC')
				->get();
				
			// get the blog photos
			$photos = Photo::select()
				->where('site_id', SITE_ID)
				->where('deleted_flag', '<>', 1)
				->where('parent_id', '=', $record->id)
				->orderByRaw('created_at ASC')
				->get();		
				
			$vdata = $this->getViewData([
				'record' => $record, 
				'records' => $records, 
				'photos' => $photos,
			]);
				
			return view($this->prefix . '.view', $vdata);				
		}
		catch (\Exception $e) 
		{
			$msg = 'Error Viewing Blog ID ' . $id;
			Event::logException(LOG_MODEL_BLOGS, LOG_ACTION_VIEW, $msg, null, $e->getMessage());
				
			$request->session()->flash('message.level', 'danger');
			$request->session()->flash('message.content', $msg . ': ' . $e->getMessage());		
			
			return redirect('/error');			
		}								
	}	
	
    public function editpost(Entry $entry)
    {		
		if (!$this->isAdmin())
             return redirect('/');
		 
		$location = isset($entry->description_short) ? $entry->description_short : Cookie::get('blogEntryLocation');
		 
		$vdata = $this->getViewData([
			'record' => $entry,
			'location' => $location,
		]);
		
		return view('entries.edit', $vdata);
    }
	
    public function updatepost(Request $request, Entry $entry)
    {
		$record = $entry;
		
		if (!$this->isAdmin())
             return redirect('/');

    	if ($this->isOwnerOrAdmin($entry->user_id))
        {				
			$record->type_flag 			= $request->type_flag;
			
			$record->title 				= $this->trimNull($request->title);
			$record->permalink			= $this->trimNull($request->permalink);
			$record->description		= $this->trimNull($request->description);			
			$record->display_date		= $this->trimNull($request->display_date);
			$record->display_date 		= Controller::getSelectedDate($request);
			$record->approved_flag = 0;
			
			try
			{
				$record->save();

				Event::logEdit(LOG_MODEL_ENTRIES, $record->title, $record->id);			
				
				$request->session()->flash('message.level', 'success');
				$request->session()->flash('message.content', 'Entry has been updated');
			}
			catch (\Exception $e) 
			{
				Event::logException(LOG_MODEL_ENTRIES, LOG_ACTION_EDIT, $this->getTextOrShowEmpty($record->title), null, $e->getMessage());
				
				$request->session()->flash('message.level', 'danger');
				$request->session()->flash('message.content', $e->getMessage());		
			}			

			return redirect($this->getReferer($request, '/entries/indexadmin')); 
		}
		else
		{
			return redirect('/');
		}
    }	
		
}
