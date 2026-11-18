<?php

use Magrathea2\MagratheaPHP;
use MagratheaContacts\Templates\Templates;
use MagratheaContacts\Templates\TemplatesControl;

// Safety: never allow this script to be served over HTTP.
if (php_sapi_name() !== 'cli') {
	http_response_code(404);
	exit;
}

include(__DIR__."/../_inc.php");
MagratheaPHP::Instance()->Dev()->StartDB();

$out = [];

// 1. ExtractVars + SyncVars
$t = new Templates();
$t->name = "tmp_test_welcome";
$t->msg_subject = "Welcome to {{new_project}}, {{first_name}}!";
$t->content = '<div>Olá, {{ first_name }}! <img src="{{image_url}}" /></div>';
$out["extracted"] = $t->ExtractVars();

// 1b. Hyphenated placeholder names (extraction + render, no DB)
$h = new Templates();
$h->msg_subject = "Lista {{year}}";
$h->content = '<td>{{presunto-01}}</td><td>{{ presunto-15 }}</td>';
$out["extracted_hyphen"] = $h->ExtractVars();
$h->SetVars(["presunto-15" => ["default" => "ninguém"]]);
$out["render_hyphen"] = $h->Render(["year" => "2027", "presunto-01" => "Fulano"]);

// 2. Insert (should auto-SyncVars)
$id = $t->Insert();
$out["inserted_id"] = $id;
$saved = new Templates($id);
$out["vars_after_insert"] = $saved->GetVars();

// 3. Render: value sent, default, missing
$saved->SetVars([
	"first_name" => ["default" => "friend"],
	"new_project" => ["default" => ""],
	"image_url" => ["default" => "https://img.default/x.png"],
]);
$out["render"] = $saved->Render(["new_project" => "MagratheaContacts"]);

// 4. Update keeping defaults: change content, keep placeholders + add one
$saved->content = '<div>Olá {{first_name}}, veja {{banner}}!</div>';
$saved->Update();
$reloaded = new Templates($id);
$out["vars_after_update"] = $reloaded->GetVars();

// 5. GetByName (source 1 or global — template has source_id NULL)
$control = new TemplatesControl();
$found = $control->GetByName("tmp_test_welcome", 1);
$out["get_by_name"] = $found ? $found->id : null;

// cleanup (db rows only)
$reloaded->Delete();
$out["cleanup"] = true;

echo json_encode($out, JSON_PRETTY_PRINT)."\n";
