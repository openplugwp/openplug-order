// OPOrder: moving, sorting, going back, and where the order is seen or not.
import { Browser, check, finish, form, path, php as run, settingsPages, suite, uninstall, url, wp } from './lib.mjs';
import { mkdirSync, writeFileSync } from 'node:fs';
const PAGE = '/wp-admin/admin.php?page=openplug-order';
const POST = '/wp-admin/admin-post.php';
const AJAX = '/wp-admin/admin-ajax.php';
const php = (code) => run(`\\OpenPlug\\Order\\load_admin();$O='\\OpenPlug\\Order'.chr(92);global $wpdb;$say=function($r){return is_wp_error($r)?$r->get_error_message():$r;};$thing=function($k)use($O){return call_user_func($O.'thing',$k);};${code}`);
const set = (values) => php(`update_option('openplug_order',array_merge(array('types'=>array('post','page','work'),'taxonomies'=>array('category','kind'),'new'=>'first','where'=>'all','next'=>'list','languages'=>1,'_setup'=>'done'),json_decode('${JSON.stringify(values)}',true)));return 1;`);

// A site with works in two kinds, that prints its lists as themes do.
mkdirSync(`${path}/wp-content/mu-plugins`, { recursive: true });
writeFileSync(`${path}/wp-content/mu-plugins/opo.php`, `<?php
add_action('init',function(){register_post_type('work',array('public'=>true,'has_archive'=>true,'show_ui'=>true,'labels'=>array('name'=>'Works'),'supports'=>array('title','editor','page-attributes')));register_taxonomy('kind','work',array('public'=>true,'show_ui'=>true,'hierarchical'=>true,'labels'=>array('name'=>'Kinds')));});
add_action('template_redirect',function(){if(!isset($_GET['opo']))return;
$t=function($a){return wp_list_pluck($a,'post_title');};$q=function($a)use($t){return $t((new WP_Query($a+array('posts_per_page'=>-1)))->posts);};
$k=(int)$_GET['opo'];$w=array('post_type'=>'work');
wp_send_json(array('main'=>$t($GLOBALS['wp_query']->posts),'query'=>$q($w),'get'=>$t(get_posts($w+array('numberposts'=>-1))),'filters'=>$t(get_posts($w+array('numberposts'=>-1,'suppress_filters'=>false))),
'title'=>$q($w+array('orderby'=>'title','order'=>'ASC')),'oldest'=>$q($w+array('orderby'=>'date','order'=>'ASC')),'rand'=>count($q($w+array('orderby'=>'rand'))),'in'=>$q($w+array('post__in'=>array_reverse(get_posts($w+array('fields'=>'ids','numberposts'=>3))),'orderby'=>'post__in')),
'kind'=>$q($w+array('tax_query'=>array(array('taxonomy'=>'kind','terms'=>$k)))),'some'=>$t((new WP_Query($w+array('posts_per_page'=>2,'paged'=>2)))->posts),
'terms'=>wp_list_pluck(get_terms(array('taxonomy'=>'kind','hide_empty'=>false)),'name'),'count'=>get_terms(array('taxonomy'=>'kind','hide_empty'=>false,'orderby'=>'count','order'=>'DESC','fields'=>'names')),
'latest'=>do_blocks('<!-- wp:latest-posts {"postsToShow":9} /-->'),'loop'=>do_blocks('<!-- wp:query {"query":{"perPage":9,"postType":"work","order":"desc","orderBy":"date","inherit":false}} --><!-- wp:post-template --><!-- wp:post-title /--><!-- /wp:post-template --><!-- /wp:query -->')));});
`);
const admin = new Browser();
const guest = new Browser();
await admin.login();
set({});
await settingsPages(admin, PAGE, 'openplug_order');
await suite(admin, 'openplug-order');
set({});
const ids = php(`$r=array();foreach(array('Sea','Moon') as $k)$r[$k]=wp_insert_term($k,'kind')['term_id'];foreach(array('A','B','C','D','E') as $i=>$n){$id=wp_insert_post(array('post_type'=>'work','post_title'=>$n,'post_status'=>'publish','post_date'=>'2026-01-0'.($i+1).' 10:00:00'));$r[$n]=$id;wp_set_object_terms($id,array($i%2?$r['Moon']:$r['Sea']),'kind');}
  foreach(array('One','Two','Three') as $i=>$n)$r[$n]=wp_insert_post(array('post_type'=>'post','post_title'=>$n,'post_status'=>'publish','post_date'=>'2026-02-0'.($i+1).' 10:00:00'));flush_rewrite_rules();return $r;`);
const site = async (where = '/work/') => JSON.parse((await guest.open(`${where}${where.includes('?') ? '&' : '?'}opo=${ids.Sea}`)).text);
const order = (list) => list.join('');
const move = (id, place, other = 0, key = 'post:work') => php(`return $say(call_user_func($O.'move',$thing('${key}'),${id},'${place}',${other}));`);

let seen = await site();
check('before the first move nothing changes', order(seen.main) === 'EDCBA' && order(seen.query) === 'EDCBA', order(seen.main));
check('moved to the top', move(ids.A, 'first') === true && move(ids.D, 'after', ids.A) === true);
seen = await site();
check('on the archive, in a query, in a block', [seen.main, seen.query].every((l) => order(l) === 'ADECB') && [...seen.loop.matchAll(/wp-block-post-title[^>]*>(?:<a[^>]*>)?(\w)/g)].map((m) => m[1]).join('') === 'ADECB', JSON.stringify([seen.main, seen.query]));
check('with get_posts()', order(seen.get) === 'ADECB' && order(seen.filters) === 'ADECB', order(seen.get));
check('page after page', order(seen.some) === 'EC', order(seen.some));
check('who asks for another order gets it', order(seen.title) === 'ABCDE' && order(seen.oldest) === 'ABCDE' && seen.rand === 5 && seen.in.length === 3, JSON.stringify([seen.title, seen.oldest, seen.in]));
check('an address too', order((await site('/work/?orderby=title&order=asc')).main) === 'ABCDE');
php(`call_user_func($O.'move',$thing('post:post'),${ids.One},'first');return 1;`);
const home = await site('/');
check('the home has the order, the block of the latest does not', home.main.indexOf('One') < home.main.indexOf('Three') && home.latest.indexOf('Three') < home.latest.indexOf('One'), JSON.stringify(home.main));
const feed = (await guest.open('/feed/')).text;
check('feeds stay by date', feed.indexOf('<title>Three') > 0 && feed.indexOf('<title>Three') < feed.indexOf('<title>One'));
check('searches too', order((await site('/?s=&post_type=work')).main) !== '', '');
const beside = (id) => php(`$GLOBALS['post']=get_post(${id});$n=get_next_post();$p=get_previous_post();return array($p?$p->post_title:'',$n?$n->post_title:'');`);
check('previous and next follow the list', beside(ids.D).join() === 'A,E' && beside(ids.A)[0] === '' && beside(ids.B)[1] === '', JSON.stringify([beside(ids.D), beside(ids.A), beside(ids.B)]));

// In one category only.
check('inside a category', move(ids.E, 'last', 0, `post:work:${ids.Sea}`) === true);
seen = await site();
check('only there', order(seen.kind) === 'ACE' && order(seen.query) === 'ADECB', JSON.stringify([seen.kind, seen.query]));
check('and on its page', order((await site('/kind/sea/')).main) === 'ACE', order((await site('/kind/sea/')).main));
php(`wp_update_post(array('ID'=>${ids.C},'post_content'=>'x'));wp_set_object_terms(${ids.C},array(${ids.Sea}),'kind');return 1;`);
check('saving a page keeps it', order((await site()).kind) === 'ACE');
check('what is not in it can not be moved there', /not in this category/.test(move(ids.B, 'first', 0, `post:work:${ids.Sea}`)));

// Back.
const undo = () => php(`return is_array($r=$say(call_user_func($O.'undo',call_user_func($O.'last_change')['id'])))?1:$r;`);
move(ids.B, 'first');
check('undo', undo() === 1 && order((await site()).query) === 'ADECB');
check('only the last, once', /can't be taken back|Undefined/.test(php(`return $say(call_user_func($O.'undo','x'));`)));
php(`return call_user_func($O.'sort_all',$thing('post:work'),'title_desc');`);
check('sorted by name', order((await site()).query) === 'EDCBA');
php(`return call_user_func($O.'sort_all',$thing('post:work'),'oldest');`);
check('sorted by date', order((await site()).query) === 'ABCDE');
undo();
check('and back', order((await site()).query) === 'EDCBA');
php(`call_user_func($O.'start_again',$thing('post:work:${ids.Sea}'));return 1;`);
check('the category follows the others again', order((await site()).kind) === 'ECA', order((await site()).kind));
undo();
check('taking an order away can be undone', order((await site()).kind) === 'ACE', order((await site()).kind));

// New ones, drafts, pages below pages.
php(`call_user_func($O.'sort_all',$thing('post:work'),'title');return 1;`);
const fresh = php(`return wp_insert_post(array('post_type'=>'work','post_title'=>'F','post_status'=>'publish'));`);
check('a new one goes first', order((await site()).query) === 'FABCDE', order((await site()).query));
set({ new: 'last' });
const end = php(`return wp_insert_post(array('post_type'=>'work','post_title'=>'G','post_status'=>'publish'));`);
check('or last', order((await site()).query) === 'FABCDEG', order((await site()).query));
php(`wp_delete_post(${fresh},true);wp_delete_post(${end},true);return 1;`);
const pages = php(`$a=wp_insert_post(array('post_type'=>'page','post_title'=>'PA','post_status'=>'publish'));$b=wp_insert_post(array('post_type'=>'page','post_title'=>'PB','post_status'=>'publish','post_parent'=>$a));$c=wp_insert_post(array('post_type'=>'page','post_title'=>'PC','post_status'=>'publish','post_parent'=>$a));return array($a,$b,$c);`);
check('pages move beside their sisters', move(pages[2], 'before', pages[1], 'post:page') === true && php(`return wp_list_pluck(get_pages(array('parent'=>${pages[0]},'sort_column'=>'menu_order')),'post_title');`).join() === 'PC,PB' && /same parent/.test(move(pages[2], 'before', pages[0], 'post:page')));

// Kinds of categories.
check('categories', move(ids.Sea, 'first', 0, 'term:kind') === true && (await site()).terms.join() === 'Sea,Moon', (await site()).terms.join());
move(ids.Moon, 'first', 0, 'term:kind');
check('and the other way', (await site()).terms.join() === 'Moon,Sea' && (await site()).count[0] === 'Sea', JSON.stringify((await site()).count));

// Only where nothing is asked; turned off.
set({ where: 'default' });
check('a list asked by date can be left by date', order((await site()).query) === 'ABCDE' && order((await site('/work/')).get) === 'EDCBA', JSON.stringify(await site()));
set({ types: [], taxonomies: [] });
seen = await site();
check('turned off, all is as before', order(seen.main) === 'EDCBA' && seen.terms.join() === 'Moon,Sea', JSON.stringify(seen.main));
set({});

// In the list of the dashboard, and from its page.
const list = (await admin.open('/wp-admin/edit.php?post_type=work')).text;
const rows = [...list.matchAll(/class="row-title"[^>]*>(\w)</g)].map((m) => m[1]).join('');
check('the list of the dashboard has the order', rows === 'ABCDE', rows);
const nonce = php(`return 1;`) && list.match(/openplugOrder = \{.*?"nonce":"(\w+)"/s)?.[1];
const ask = (browser, fields) => browser.post(AJAX, { action: 'openplug_order_move', _ajax_nonce: nonce, key: 'post:work', ...fields });
const dragged = await ask(admin, { id: ids.E, place: 'before', other: ids.A });
check('dragged', dragged.status === 200 && JSON.parse(dragged.text).success && order((await site()).query) === 'EABCD', dragged.text.slice(0, 200));
const taken = await admin.post(AJAX, { action: 'openplug_order_undo', _ajax_nonce: nonce, key: 'post:work', undo: JSON.parse(dragged.text).data?.undo });
check('and taken back', JSON.parse(taken.text).success && order((await site()).query) === 'ABCDE', taken.text.slice(0, 200));
// Quick Edit saves the number written in the page: after a move it must be the new one.
const numbered = (await admin.open('/wp-admin/edit.php?post_type=work')).text;
const again = JSON.parse((await ask(admin, { id: ids.E, place: 'before', other: ids.A, shown: [ids.A, ids.B, ids.C, ids.D, ids.E].join() })).text).data.numbers;
check('the page is told the new numbers', [ids.E, ids.A, ids.B, ids.C, ids.D].every((id, i) => again[id] === i + 1), JSON.stringify(again));
await admin.post(AJAX, { action: 'inline-save', _inline_edit: numbered.match(/id="_inline_edit" name="_inline_edit" value="(\w+)"/)[1], post_type: 'work', post_view: 'list', screen: 'edit-work', post_ID: ids.E, post_title: 'E', post_name: 'e', _status: 'publish', menu_order: again[ids.E] });
check('Quick Edit leaves it where it is', order((await site()).query) === 'EABCD', order((await site()).query));
move(ids.E, 'last');
for (const by of ['title', 'date']) check(`sorted by a column: ${by}`, (await admin.open(`/wp-admin/edit.php?post_type=work&orderby=${by}&order=desc`)).status === 200);
const arrange = (await admin.open(`${PAGE}&arrange=post:work`)).text;
await admin.post(POST, form(arrange, 'openplug_order_sort').filter(([k]) => k !== 'by').concat([['by', 'title_desc']]));
check('sorted from its page', order((await site()).query) === 'EDCBA');

// Who can.
wp('user', 'create', 'opoa', 'opoa@example.test', '--role=author', '--user_pass=opoa');
const author = new Browser();
await author.login('opoa', 'opoa');
const was = order((await site()).query);
check('not without its key', (await ask(admin, { _ajax_nonce: 'x', id: ids.A, place: 'first' })).status === 403);
check('not for authors, nor strangers', (await ask(author, { id: ids.A, place: 'first' })).status === 403 && (await ask(guest, { id: ids.A, place: 'first' })).status >= 400 && order((await site()).query) === was);
const direct = php(`$u=get_user_by('login','opoa');wp_set_current_user($u->ID);return call_user_func($O.'may_order',$thing('post:work'));`);
check('nor from code', direct === false);

// Many.
const many = php(`$v=array();for($i=0;$i<10000;$i++)$v[]="(1,NOW(),NOW(),'','M$i','','publish','m-$i','','',NOW(),NOW(),'','work')";foreach(array_chunk($v,1000) as $c)$wpdb->query("INSERT INTO $wpdb->posts (post_author,post_date,post_date_gmt,post_content,post_title,post_excerpt,post_status,post_name,to_ping,pinged,post_modified,post_modified_gmt,post_content_filtered,post_type) VALUES ".implode(',',$c));
  $id=(int)$wpdb->get_var("SELECT ID FROM $wpdb->posts WHERE post_title='M77'");$t=microtime(true);$r=$say(call_user_func($O.'move',$thing('post:work'),$id,'first'));$s=microtime(true)-$t;$first=$wpdb->get_var("SELECT post_title FROM $wpdb->posts WHERE post_type='work' ORDER BY menu_order,post_date DESC,ID DESC LIMIT 1");$t=microtime(true);call_user_func($O.'undo',call_user_func($O.'last_change')['id']);return array($r,round($s,2),$first,round(microtime(true)-$t,2));`);
check('ten thousand: moved in less than five seconds, and back', many[0] === true && many[1] < 5 && many[2] === 'M77' && many[3] < 5, JSON.stringify(many));
// The database refuses, or the server dies, half way through thousands of numbers: the order is still the one of before.
const kept = () => php(`return $wpdb->get_row("SELECT MIN(menu_order),MAX(menu_order),SUM(menu_order) FROM $wpdb->posts WHERE post_type='work'",ARRAY_N);`).join();
php(`call_user_func($O.'sort_all',$thing('post:work'),'title');return 1;`);
const before = kept() + php(`return implode($wpdb->get_col("SELECT ID FROM $wpdb->posts WHERE post_type='work' ORDER BY menu_order LIMIT 50"));`);
const now = () => kept() + php(`return implode($wpdb->get_col("SELECT ID FROM $wpdb->posts WHERE post_type='work' ORDER BY menu_order LIMIT 50"));`);
const half = (what) => `$n=0;add_filter('query',function($q)use(&$n){if(0===strpos($q,'UPDATE')&&false!==strpos($q,'SET menu_order = CASE')&&++$n===5)${what};return $q;});$wpdb->suppress_errors(true);return $say(call_user_func($O.'sort_all',$thing('post:work'),'title_desc'));`;
const refusal = php(half("return 'NOT A QUERY'"));
check('refused half way, the order stays', /left as it was/.test(refusal) && now() === before, refusal);
let died = false;
try { php(half('posix_kill(getmypid(),9)')); } catch { died = true; }
check('killed half way, the order stays', died && now() === before, now());
const seconds = JSON.parse((await guest.open(`/work/?opo=${ids.Sea}`)).text) && await (async () => { const t = Date.now(); await guest.open('/work/'); return (Date.now() - t) / 1000; })();
check('ten thousand: the archive opens quickly', seconds < 3, seconds);
php(`$wpdb->query("DELETE FROM $wpdb->posts WHERE post_title LIKE 'M%' AND post_name LIKE 'm-%'");wp_cache_flush();return 1;`);

const left = uninstall('openplug-order');
check('nothing left', left.length === 0, left);
check('the order of the posts stays in the field of WordPress, that inside categories goes', run(`global $wpdb;return (int)$wpdb->get_var("SELECT MAX(menu_order) FROM $wpdb->posts WHERE post_type='work'")>0&&!(int)$wpdb->get_var("SELECT SUM(term_order) FROM $wpdb->term_relationships");`));
finish('order');
