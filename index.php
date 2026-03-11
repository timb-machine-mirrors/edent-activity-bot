<?php
	/*
	*	"This code is not a code of honour... no highly esteemed code is commemorated here... nothing valued is here."
	*	"What is here is dangerous and repulsive to us. This message is a warning about danger."
	*	This is a rudimentary, single-file, low complexity, minimum functionality, ActivityPub server.
	*	For educational purposes only.
	*	The Server produces an Actor who can be followed.
	*	The Actor can send messages to followers.
	*	The message can have linkable URls, hashtags, and mentions.
	*	An image and alt text can be attached to the message.
	*	The Server saves logs about requests it receives and sends.
	*	This code is NOT suitable for production use.
	*	SPDX-License-Identifier: AGPL-3.0-or-later
	*	This code is also "licenced" under CRAPL v0 - https://matt.might.net/articles/crapl/
	*	"Any appearance of design in the Program is purely coincidental and should not in any way be mistaken for evidence of thoughtful software construction."
	*	For more information, please re-read.
	*/

	//	Preamble: Set your details here
	//	This is where you set up your account's name and bio.
	//	You also need to provide a public/private keypair.
	//	The posting endpoint is protected with a password that also needs to be set here.

	//	Set up the Actor's information here, or in the .env file
	$env = parse_ini_file( ".env" );
	//	Edit these:
	$username = rawurlencode( $env["USERNAME"] );	//	Type the @ username that you want. Do not include an "@".
	$realName = $env["REALNAME"];   //	The bot's "real" name.
	$summary  = $env["SUMMARY" ];   //	The bio of your bot.
	$birthday = $env["BIRTHDAY"];   //	The "joined" date of your bot.
	                                //	Must be in RFC3339 format. E.g. "2024-02-29T12:34:56Z".
	$language = $env["LANGUAGE"];   //	This is the primary human language used by your bot.
	                                //	Must be a 2 letter ISO 639-1 code. E.g. "en".
	$banner   = $env["BANNER"  ];   //	Filename of the banner graphic relative to the root.
	$avatar   = $env["AVATAR"  ];   //	Filename of the avatar graphic relative to the root.
	$oldName  = $env["OLD_NAME"];   //	To transfer followers from an old account, enter the full account URl.
	                                //	For example "https://example.social/users/username"
	$atproto  = $env["DID"     ];   //	To set a BSky handle. For example "did:plc:abc123".
	                                //	See https://atproto.com/specs/handle#handle-resolution
	$maxLogs  = $env["MAX_LOGS"];   //	Maximum number of log files to keep.

	//	Generate locally or from https://cryptotools.net/rsagen
	//	Newlines must be replaced with "\n".
	$key_private = str_replace( search: '\n', replace: "\n", subject: $env["KEY_PRIVATE"] );
	$key_public  = str_replace( search: '\n', replace: "\n", subject: $env["KEY_PUBLIC"]  );

	//	Password for sending messages.
	$password = $env["PASSWORD"];	//	Generate with password_hash( "Y0ur_p4s5w0rd", PASSWORD_DEFAULT );

	/** No need to edit anything below here. But please go exploring! **/

	//	Uncomment these headers if you want to run conformance tests using
	//	https://socialweb.coop/activitypub/actor/tester/
	// header( "Access-Control-Allow-Origin: *" );
	// header( "Access-Control-Allow-Headers: accept, content-type" );
	// header( "Vary: Origin" );

	//	Ensure PHP >= 8.5
	if ( PHP_VERSION_ID < 80500 ) { echo "PHP Version >= 8.5 is required."; die(); }

	//	Internal data
	$server = $_SERVER["SERVER_NAME"];	//	Do not change this!

	//	Some requests require a User-Agent string.
	define( "USERAGENT", "activity-bot/0.0" );

	//	Set up where to save logs, posts, and images.
	//	You can change these directories to something more suitable if you like.
	$data = "data";
	$directories = [
		"data"       => "{$data}",
		"inbox"      => "{$data}/inbox",
		"followers"  => "{$data}/followers",
		"following"  => "{$data}/following",
		"logs"       => "{$data}/logs",
		"posts"      => "posts",
		"media"      => "media",
		"images"     => "media/images",
		"videos"     => "media/videos",
		"audios"     => "media/audios",
		"quotes"     => "quotes",
	];
	//	Create the directories if they don't already exist.
	foreach ( $directories as $directory ) {
		if( !is_dir( $directory ) ) { mkdir( $data ); mkdir( $directory ); }
	}

	//	Generate placeholder images if they aren't set.
	list( $banner, $banner_mime, $avatar, $avatar_mime ) = generate_user_images( $banner, $avatar );
	
	//	Get the information sent to this server.
	$input = file_get_contents( "php://input" );
	$body  = json_decode( json: $input, associative: true );
	//	Format it nicely for the logs.
	$bodyData = print_r( $body, true );
	
	//	If the root has been requested, manually set the path to `/`
	!empty( $_GET["path"] ) ? $path = $_GET["path"] : $path = "/";

	//	Routing:
	//	The .htaccess changes /whatever to /?path=whatever
	//	This runs the function of the path requested.
	switch ( $path ) {
		case ".well-known/webfinger":         //	Mandatory. Static.
			webfinger();
		case ".well-known/nodeinfo":          //	Optional. Static.
			wk_nodeinfo();
		case ".well-known/host-meta":         //	Optional? Static.
			meta();
		case ".well-known/atproto-did":       //	Optional. https://atproto.com/specs/handle#handle-resolution.
			atproto();
		case "nodeinfo/2.1":                  //	Optional. Static.
			nodeinfo();
		case rawurldecode( $username ):       //	Mandatory. Static
		case "@" . rawurldecode( $username ): //	Some software assumes usernames start with an `@`
			username();
		case "following":                     //	Mandatory. Can be static or dynamic.
			following();
		case "followers":                     //	Mandatory. Can be static or dynamic.
			followers();
		case "followers_synchronization" :    //	Optional. Used for showing followers
			followers_synchronization();
		case "inbox":                         //	Mandatory. Used to receive requests.
			inbox();
		case "outbox":                        //	Optional. Dynamic.
			outbox();
		case "action/send":                   //	API for posting content to the Fediverse.
			send();
		case "action/users":                  //	API for interacting with Fediverse users.
			action_users();
		case "action/delete":                 //	API for deleting a post.
			action_delete();
		case "post":                          //	Render single post as HTML.
			view( "post" );
		case "/":                             //	User interface for seeing what the user has posted.
			view( "home" );
		case "banner":                        //	Autogenerated user banner.
			image( "banner" );
		case "avatar":                        //	Autogenerated user avatar.
			image( "avatar" );
		default:                              //	Anything else, 404 it.
			http_response_code( 404 );
			die();
	}

	//	The WebFinger Protocol is used to identify accounts.
	//	It is requested with `example.com/.well-known/webfinger?resource=acct:username@example.com`
	//	This server only has one user, so it ignores the query string and always returns the same details.
	//	https://docs.joinmastodon.org/spec/webfinger/
	//	https://www.w3.org/community/reports/socialcg/CG-FINAL-apwf-20240608/
	function webfinger():null {
		global $username, $server;

		//	Build the response.
		$webfinger = [
			"subject" => "acct:{$username}@{$server}",
			"links" => [
				[
					"rel"  => "self",
					"type" => "application/activity+json",
					"href" => "https://{$server}/{$username}"
				]
			]
		];
		header( "Content-Type: application/json" );
		echo json_encode( $webfinger );
		die();
	}

	//	User:
	//	Requesting `example.com/username` returns a JSON document with the user's information.
	//	This is also known as an "actor document"
	//	https://github.com/mastodon/blog/blob/master/content/posts/2018-06-23_How-to-implement-a-basic-activitypub-server.md#the-actor
	//	https://www.w3.org/community/reports/socialcg/CG-FINAL-apwf-20240608/#reverse-discovery
	function username():null {
		global $username, $realName, $summary, $banner, $banner_mime, $avatar, $avatar_mime, $birthday, $oldName, $server, $key_public;

		//	Was HTML requested?
		//	If so, probably a browser. Redirect to homepage.
		foreach ( getallheaders() as $name => $value ) {
			if ( "Accept" == $name ) {
				$accepts = explode( ",", $value );
				if ( "text/html" == $accepts[0] ) {
					header( "Location: https://{$server}/" );
					die();
				}
			}
		}

		//	Has this user been migrated from a different account?
		//	If so, they will have an "alsoKnownAs" which needs to be part of their profile.
		$aka = ( "" != $oldName ) ? $oldName : "";
	
		//	Build the user.
		$user = [
			"@context" => [
				"https://www.w3.org/ns/activitystreams",
				"https://w3id.org/security/v1"
			],
			                       "id" => "https://{$server}/{$username}",
			                     "type" => "Application",
			                "following" => "https://{$server}/following",
			                "followers" => "https://{$server}/followers",
			                    "inbox" => "https://{$server}/inbox",
			                   "outbox" => "https://{$server}/outbox",
			        "preferredUsername" =>  rawurldecode( $username ),
			                     "name" =>  $realName,
			                  "summary" =>  $summary,
			                      "url" => "https://{$server}/{$username}",
			"manuallyApprovesFollowers" =>  false,
			             "discoverable" =>  true,
						    "indexable" =>  true,
			                "published" => $birthday,
			              "alsoKnownAs" => $aka,
			"icon" => [
				     "type" => "Image",
				"mediaType" =>  $avatar_mime,
				      "url" =>  $avatar
			],
			"image" => [
				     "type" => "Image",
				"mediaType" =>  $banner_mime,
				      "url" =>  $banner
			],
			"publicKey" => [
				"id"           => "https://{$server}/{$username}#main-key",
				"owner"        => "https://{$server}/{$username}",
				"publicKeyPem" => $key_public
			]
		];
		header( "Content-Type: application/activity+json" );
		echo json_encode( $user );
		die();
	}

	//	Follower / Following:
	//	These JSON documents show how many users are following / followers-of this account.
	//	The information here is self-attested. So you can lie and use any number you want.
	//	https://w3c.github.io/activitypub/#following
	//	Pagination rules as per:
	//	https://socialhub.activitypub.rocks/t/list-of-followers-isnt-available-to-mastodon/4717/9
	function following():null {
		global $server, $directories;

		//	Get all the files.
		$following_files = glob( $directories["following"] . "/" . "*.json" );
		//	Number of users.
		$totalItems = count( $following_files );

		//	Sort users by most recent first.
		usort( $following_files, function( $a, $b ) {
			return filemtime( $b ) - filemtime( $a );
		});

		//	Create a list of all accounts being followed.
		$items = [];
		foreach ( $following_files as $following_file ) {
			$following = json_decode( file_get_contents( $following_file ), true );
			$items[] = $following["id"];
		}

		//	Which page, if any, has been requested?
		if ( !isset( $_GET["page"] ) ) {
			//	No page, so show the link to the pagination.
			$following = [
				"@context" => "https://www.w3.org/ns/activitystreams",
				      "id" => "https://{$server}/following",
				    "type" => "OrderedCollection",
			  "totalItems" =>  $totalItems,
				   "first" => "https://{$server}/following?page=1"
			];
			header( "Content-Type: application/activity+json" );
			echo json_encode( $following );
			die();
		} else {
			$page = (int)$_GET["page"];
			$id = "https://{$server}/following?page={$page}";
		}

		//	Pagination.
		$batchSize = 20;
		$batches = array_chunk( $items, $batchSize );
		$following_batch = $batches[$page - 1];

		//	Build the list.
		$following = [
			"@context" => "https://www.w3.org/ns/activitystreams",
			      "id" => $id,
			    "type" => "OrderedCollectionPage",
		  "totalItems" => $totalItems,
		      "partOf" => "https://{$server}/following",
		"orderedItems" => $following_batch,
		       "first" => "https://{$server}/following?page=1"
		];

		//	Next and Prev pagination links if necessary.
		if ( $page < sizeof( $batches ) ) {
			$following["next"] =  "https://{$server}/following?page=" . $page + 1;
		}

		if ( $page > 1 ) {
			$following["prev"] =  "https://{$server}/following?page=" . $page - 1;
		}

		header( "Content-Type: application/activity+json" );
		echo json_encode( $following );
		die();
	}

	//	As above.
	//	https://w3c.github.io/activitypub/#followers
	function followers():null {
		global $server, $directories, $username;
		//	The number of followers is self-reported.
		//	You can set this to any number you like.
		
		//	Get all the files.
		$follower_files = glob( $directories["followers"] . "/" . "*.json" );
		//	Number of users.
		$totalItems = count( $follower_files );

		//	Sort users by most recent first.
		usort( $follower_files, function( $a, $b ) {
			return filemtime( $b ) - filemtime( $a );
		});

		//	Create a list of everyone being followed.
		$items = [];
		foreach ( $follower_files as $follower_file ) {
			$following = json_decode( file_get_contents( $follower_file ), true );
			$items[] = $following["id"];
		}

		//	Which page, if any, has been requested?
		if ( !isset( $_GET["page"] ) ) {
			//	No page, so show the link to the pagination.
			$followers = [
				"@context" => "https://www.w3.org/ns/activitystreams",
				      "id" => "https://{$server}/followers",
				    "type" => "OrderedCollection",
			  "totalItems" => $totalItems,
				   "first" => "https://{$server}/followers?page=1"
			];
			header( "Content-Type: application/activity+json" );
			echo json_encode( $followers );
			die();
		} else {
			$page = (int)$_GET["page"];
			$id = "https://{$server}/followers?page={$page}";
		}

		//	Pagination.
		$batchSize = 20;
		$batches = array_chunk( $items, $batchSize );
		$followers_batch = $batches[$page - 1];

		//	Build the list.
		$followers = [
			"@context" => "https://www.w3.org/ns/activitystreams",
			      "id" => $id,
			    "type" => "OrderedCollectionPage",
		  "totalItems" => $totalItems,
		      "partOf" => "https://{$server}/followers",
		"orderedItems" => $followers_batch,
		       "first" => "https://{$server}/followers?page=1"
		];

		//	Next and Prev pagination links if necessary.
		if ( $page < sizeof( $batches ) ) {
			$followers["next"] =  "https://{$server}/followers?page=" . $page + 1;
		}

		if ( $page > 1 ) {
			$followers["prev"] =  "https://{$server}/followers?page=" . $page - 1;
		}

		header( "Content-Type: application/activity+json" );
		echo json_encode( $followers );
		die();
	}

	//	Follower Synchronisation request.
	//	This allows remote servers to make sure they have an up-to-date list of this server's followers.
	//	https://docs.joinmastodon.org/spec/activitypub/#follower-synchronization-mechanism
	function followers_synchronization():null {
		global $directories, $server;

		//	Host that made the request can be found in the signature.
		//	Get the headers send with the request.
		$headers = getallheaders();
		//	Ensure the header keys match the format expected by the signature.
		$headers = array_change_key_case( $headers, CASE_LOWER );
		//	Examine the signature.
		$signatureHeader = $headers["signature"];
		//	Extract key information from the Signature header.
		$signatureParts = [];
		//	Converts 'a=b,c=d e f' into ["a"=>"b", "c"=>"d e f"]
		               // word="text"
		preg_match_all( '/(\w+)="([^"]+)"/', $signatureHeader, $matches );
		foreach ( $matches[1] as $index => $key ) {
			$signatureParts[$key] = $matches[2][$index];
		}

		//	Get the Public Key:
		//	The link to the key might be sent with the body, but is always sent in the Signature header.
		//	This is usually in the form `https://example.com/user/username#main-key`
		$publicKeyURL = $signatureParts["keyId"];

		//	Get the host.
		$host = Uri\Rfc3986\Uri::parse( $publicKeyURL )->getHost();

		//	Is the domain host name valid?
		$host = filter_var( $host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME );
		if ( $host == false )	{
			//	Something dodgy is going on!
			http_response_code( 401 );
			echo "Bad domain value";
			die();
		}
		
		//	Get all the follower files.
		$follower_files = glob( $directories["followers"] . "/" . "*.json" );
		
		//	Return only the users with accounts on the requesting domain.
		$items_filtered = [];

		foreach ( $follower_files as $follower_file ) {
			$following = json_decode( file_get_contents( $follower_file ), true );
			$following_id = $following["id"];
			$following_host = Uri\Rfc3986\Uri::parse( $following_id )->getHost();
			if ( $host === $following_host ) {
				$items_filtered[] = $following_id;
			}
		}

		//	Build the response.
		$followers = [
			"@context" => "https://www.w3.org/ns/activitystreams",
				  "id" => "https://{$server}/followers?domain={$host}",
				"type" => "OrderedCollection",
		"orderedItems" => $items_filtered

		];
		header( "Content-Type: application/activity+json" );
		echo json_encode( $followers );
		die();
	}

	//	Inbox:
	//	The `/inbox` is the main server. It receives all requests.
	//	This is not viewable by end-users. It is just a destination for requests.
	function inbox():null {
		global $body, $server, $username, $directories;

		//	Get the message, type, and ID.
		$inbox_message = $body;
		$inbox_type = $inbox_message["type"];

		//	This inbox only sends responses to follow / unfollow requests.
		//	A remote server sends the inbox a follow request which is a JSON file saying who they are.
		//	The details of the remote user's server is saved to a file so that future messages can be delivered to the follower.
		//	An accept request is cryptographically signed and POSTed back to the remote server.
		if ( "Follow" == $inbox_type ) {
			//	Validate HTTP Message Signature.
			if ( !verifyHTTPSignature() ) {
				http_response_code( 401 );
				die();
			}

			//	Get the parameters.
			$follower_id    = $inbox_message["id"];    //	E.g. https://mastodon.social/(unique_id)
			$follower_actor = $inbox_message["actor"]; //	E.g. https://mastodon.social/users/Edent
			
			//	Get the actor's profile as JSON.
			$follower_actor_details = getDataFromURl( $follower_actor );

			//	Save the actor's data in `/data/followers/`
			$follower_filename = urlencode( $follower_actor );
			file_put_contents( $directories["followers"] . "/{$follower_filename}.json", json_encode( $follower_actor_details ) );
			
			//	Get the new follower's Inbox.
			$follower_inbox = $follower_actor_details["inbox"];

			//	Response Message ID.
			//	This isn't used for anything important so could just be a random number.
			$guid = uuid();

			//	Create the Accept message to the new follower.
			$message = [
				"@context" => "https://www.w3.org/ns/activitystreams",
				"id"       => "https://{$server}/{$guid}",
				"type"     => "Accept",
				"actor"    => "https://{$server}/{$username}",
				"object"   => [
					"@context" => "https://www.w3.org/ns/activitystreams",
					"id"       =>  $follower_id,
					"type"     =>  $inbox_type,
					"actor"    =>  $follower_actor,
					"object"   => "https://{$server}/{$username}",
				]
			];

			//	The Accept is POSTed to the inbox on the server of the user who requested the follow.
			sendMessageToSingle( $follower_inbox, $message );
		} else {
			//	Messages to ignore.
			//	Some servers are very chatty. They send lots of irrelevant messages.
			//	Before even bothering to validate them, we can delete them.

			//	This server doesn't handle Add, Remove, Reject, Favourite, Replies, Repost.
			//	See https://www.w3.org/wiki/ActivityPub/Primer
			if ( "Add"      == $inbox_type ||
			     "Remove"   == $inbox_type ||
			     "Reject"   == $inbox_type ||
			     "Like"     == $inbox_type ||
			     "Create"   == $inbox_type ||
			     "Announce" == $inbox_type ) {
				//	Pretend to accept the message.
				//	If the message isn't accepted, the remote server may try to repeatedly send it.
				http_response_code( 202 );
				die();
			}

			//	Validate HTTP Message Signature.
			if ( !verifyHTTPSignature() ) {
				http_response_code( 401 );
				die();
			}

			//	Do something with the message.
			if ( "Undo" == $inbox_type ) {
				//	If this is an Undo (Unfollow) try to process it.
				undo( $inbox_message );
			} else if ( "QuoteRequest" == $inbox_type ) {
				//	If this is an Quote, accept it.
				quoteAccept( $inbox_message );
			} else {
				//	Ignore everything else.
				//	Send a fake accept header.
				//	If the message isn't accepted, the remote server may try to repeatedly send it.
				http_response_code( 202 );
				die();
			}
		}
		
		//	If the message is valid, save the message in `/data/inbox/`
		//	The message might have its own object.
		if ( isset( $inbox_message["object"]["id"] ) ) {
			$messageID = $inbox_message["object"]["id"];
		} else {
			$messageID = $inbox_message["id"];
		}
		$uuid = uuid( $messageID );
		$inbox_filename = $uuid . "." . urlencode( $inbox_type ) . ".json";
		file_put_contents( $directories["inbox"] . "/{$inbox_filename}", json_encode( $inbox_message ) );
		prune_logs( $directories["inbox"], "*.json" );
		
		//	Let the server know the request has been processed.
		http_response_code( 200 );
		die();
	}

	//	Unique ID:
	//	Every message sent should have a unique ID.
	//	This can be anything you like. Some servers use a random number.
	//	I prefer a date-sortable string.
	function uuid( string|null $id = null):string {
		//	UUIDs that this server *sends* will be [timestamp]-[random].
		//	`65e99ab4-5d43-f074-b43e-463f9c5cf05c`
		if ( is_null( $id ) ) {
			return sprintf( "%08x-%04x-%04x-%04x-%012x",
				time(),
				mt_rand(0, 0xffff),
				mt_rand(0, 0xffff),
				mt_rand(0, 0x3fff) | 0x8000,
				mt_rand(0, 0xffffffffffff)
			);
		} else {
			//	UUIDs that this server *saves* will be [timestamp]-[hash of message ID].
			//	`65eadace-8f434346648f6b96df89dda901c5176b10a6d83961dd3c1ac88b59b2dc327aa4`
			return sprintf( "%08x", time() ) . "-" . hash( "sha256", $id );
		}
	}

	//	Headers:
	//	Every message that your server sends needs to be cryptographically signed with your Private Key.
	//	This is a complicated process.
	//	https://blog.joinmastodon.org/2018/07/how-to-make-friends-and-verify-requests/
	function generate_signed_headers( array|null $message, string $host, string $path, string $method ):array {
		global $server, $username, $key_private;
	
		//	Location of the Public Key.
		$keyId  = "https://{$server}/{$username}#main-key";

		//	Get the Private Key.
		$signer = openssl_get_privatekey( $key_private );

		//	Timestamp this message was sent.
		$date   = date( "D, d M Y H:i:s \G\M\T" );

		//	There are subtly different signing requirements for POST and GET.
		if ( "POST" == $method ) {
			//	Encode the message object to JSON.
			$message_json = json_encode( $message );
			//	Generate signing variables.
			$hash   = hash( algo: "sha256", data: $message_json, binary: true );
			$digest = base64_encode( $hash );

			//	Sign the path, host, date, and digest.
			$stringToSign = "(request-target): post $path\nhost: $host\ndate: $date\ndigest: SHA-256=$digest";
			
			//	The signing function returns the variable $signature.
			//	https://www.php.net/manual/en/function.openssl-sign.php
			openssl_sign(
				$stringToSign,
				$signature,
				$signer,
				OPENSSL_ALGO_SHA256
			);
			//	Encode the signature.
			$signature_b64 = base64_encode( $signature );

			//	Full signature header.
			$signature_header = 'keyId="' . $keyId . '",algorithm="rsa-sha256",headers="(request-target) host date digest",signature="' . $signature_b64 . '"';

			//	Add Follower Synchronization Header.
			//	https://docs.joinmastodon.org/spec/activitypub/#follower-synchronization-mechanism
			$sync = "collectionId='https://{$server}/followers'," .
			        "url='https://{$server}/{$username}/followers_synchronization'," .
					"digest='" . followers_digest( $host ) . "'";

			//	Header for POST request.
			$headers = [
				        "Host: {$host}",
				        "Date: {$date}",
				      "Digest: SHA-256={$digest}",
				   "Signature: {$signature_header}",
				"Content-Type: application/activity+json",
				      "Accept: application/activity+json",
  "Collection-Synchronization: {$sync}",
			];
		} else if ( "GET" == $method ) {
			//	Sign the path, host, date - NO DIGEST because there's no message sent.
			$stringToSign = "(request-target): get $path\nhost: $host\ndate: $date";
			
			//	The signing function returns the variable $signature.
			//	https://www.php.net/manual/en/function.openssl-sign.php
			openssl_sign(
				$stringToSign,
				$signature,
				$signer,
				OPENSSL_ALGO_SHA256
			);
			//	Encode the signature.
			$signature_b64 = base64_encode( $signature );

			//	Full signature header.
			$signature_header = 'keyId="' . $keyId . '",algorithm="rsa-sha256",headers="(request-target) host date",signature="' . $signature_b64 . '"';

			//	Header for GET request.
			$headers = [
				        "Host: {$host}",
				        "Date: {$date}",
				   "Signature: {$signature_header}",
				      "Accept: application/activity+json, application/json",
			];
		} else {
			//	PATCH, DELETE, and other HTTP methods are unsupported.
			$headers = [];
		}

		return $headers;
	}

	//	Synchronisation requires a digest.
	//	https://docs.joinmastodon.org/spec/activitypub/#digest-calculation
	function followers_digest( string $host ):string {
		global $directories;

		//	Get all the current followers.
		$follower_files = glob( $directories["followers"] . "/" . "*.json" );

		//	Return only the users from this domain.
		$items_filtered = [];

		foreach ( $follower_files as $follower_file ) {
			$following = json_decode( file_get_contents( $follower_file ), true );
			$following_id = $following["id"];
			$following_domain = Uri\Rfc3986\Uri::parse( $following_id )->getHost();
			if ( $host === $following_domain ) {
				$items_filtered[] = $following_id;
			}
		}

		//	Get the XOR of the SHA256 hashes.
		$xor_result = array_fill( start_index: 0, count: 32, value: 0 );	//	SHA256 hashes are 32 bytes long.

		foreach ( $items_filtered as $item ) {
			$hash = hash( algo: "sha256", data: $item, binary: true );
			for ( $i = 0; $i < 32; $i++ ) {
				$xor_result[$i] ^= ord( $hash[$i] );	//	XOR each byte.
			}
		}

		//	Return the hex representation.
	    return bin2hex( implode( "", array_map( "chr", $xor_result ) ) );	//	Convert to hex.
	}

	//	Serves `.well-known/host-meta`
	//	Extensible Resource Descriptor (XRD). Advertises existence of WebFinger.
	//	https://docs.joinmastodon.org/dev/routes/#host-meta
	//	https://www.ietf.org/archive/id/draft-hammer-hostmeta-17.html
	function meta():null {
		global $server;

		header( "Content-Type: application/xrd+xml" );

echo <<< XML
<?xml version="1.0" encoding="UTF-8"?>
<XRD xmlns="http://docs.oasis-open.org/ns/xri/xrd-1.0">
  <Link rel="lrdd" template="https://{$server}/.well-known/webfinger?resource={uri}"/>
</XRD>
XML;
		die();
	}

	//	User Interface for Homepage.
	//	This creates a basic HTML page. This content appears when someone visits the root of your site.
	function view( string $style ):null {
		global $username, $server, $realName, $summary, $banner, $avatar, $directories;
		
		//	Encode the details for echoing into the HTML.
		$rawUsername = rawurldecode( $username );
		$description = $summary |> strip_tags(...) |> ( fn ( $str ) => substr( $str, 0, 50 ) ) |> htmlspecialchars(...);
		$realName = htmlspecialchars( $realName );
		$username = htmlspecialchars( $username );
		$title = "";
		
		$message_files = [];
		if ( "post" == $style ) {
			//	Which post, if any, has been requested?
			//	Show a single post.
			if ( isset( $_GET["id"] ) ) {
				$filename = $directories["posts"] . "/" . $_GET["id"] . ".json";
				$postData = json_decode(
					file_get_contents( $filename, true )
				);

				$title = $postData->content |> strip_tags(...) |> ( fn( $str ) => substr( $str, 0, 50 ) ) |> htmlspecialchars(...);
				$message_files = [$filename];
			}
		} else {
			//	Show all posts
			//	Get all the files in the directory
			$message_files = array_reverse( glob( $directories["posts"] . "/" . "*.json") );
		}
		
		//	Counters for followers, following, and posts
		$follower_files  = glob( $directories["followers"] . "/" . "*.json" );
		$totalFollowers  = count( $follower_files );
		$following_files = glob( $directories["following"] . "/" . "*.json" );
		$totalFollowing  = count( $following_files );
		$post_files      = glob( $directories["posts"] . "/*.json" );
		$totalPosts      = count ( $post_files );

		//	Show the HTML page
echo <<< HTML
<!DOCTYPE html>
<html lang="en-GB">
	<head>
		<meta charset="UTF-8">
		<meta name="viewport" content="width=device-width, initial-scale=1.0">
		<meta property="og:url" content="https://{$server}">
		<meta property="og:type" content="website">
		<meta property="og:title" content="{$realName}">
		<meta property="og:description" content="{$description}">
		<meta property="og:image" content="{$banner}">
		<title>{$realName} {$title}</title>
		<style>
			* { max-width: 100%; }
			body { max-width: 50em; margin: 0 auto; padding: 0; font-family: sans-serif; word-wrap: break-word; }
			address { font-style: normal; }
			img { max-width: 50%; }
			.h-feed > header { text-align: center; margin: 0 auto; }
			.h-feed .u-photo { max-height: 8vw; max-width:100%; min-height: 5em; }
			.h-feed .about { background-color: #F5F5F5; padding: 1em; }
			.h-feed > ul {  padding-left: 0; list-style-type: none; }
			.h-entry time { font-weight: bold; }
		</style>
	</head>
	<body>
		<main class="h-feed">
			<header>
				<div class="banner">
					<img src="{$banner}" alt="" class="u-feature"><br>
					<img src="{$avatar}" alt="icon" class="u-photo">
				</div>
				<address>
					<h1 class="p-name p-author">{$realName}</h1>
					<h2><a class="p-nickname u-url" rel="author" href="https://{$server}/{$username}">@{$rawUsername}@{$server}</a></h2>
				</address>
				<p class="p-summary">{$summary}</p>
				<p>Posts: {$totalPosts} | Following: {$totalFollowing} | Followers: {$totalFollowers}</p>
				<div class="about">
					<p><a href="https://gitlab.com/edent/activity-bot/">This software is licenced under AGPL 3.0</a>.</p>
					<p>This site is a basic <a href="https://www.w3.org/TR/activitypub/">ActivityPub</a> server designed to be <a href="https://shkspr.mobi/blog/2024/02/activitypub-server-in-a-single-file/">a lightweight educational tool</a>.</p>
				</div>
			</header>
			<ul>
HTML;

		//	There may be lots of messages. The UI will only show 1,000.
		$message_files = array_slice( array: $message_files, offset: 0, length: 1000 );

		//	Loop through the messages, get their content:
		//	Ensure messages are in the right order.
		$messages_ordered = [];
		foreach ( $message_files as $message_file ) {
			//	Get the contents of the JSON.
			$message = json_decode( file_get_contents( $message_file ), true );

			$published = $message["published"];

			//	Place in an array where the key is the timestamp.
			$messages_ordered[$published] = $message;
		}

		//	HTML is *probably* sanitised by the sender. But let's not risk it, eh?
		//	Using the allow-list from https://docs.joinmastodon.org/spec/activitypub/#sanitization
		$allowed_elements = ["p", "span", "br", "a", "del", "pre", "code", "em", "strong", "b", "i", "u", "ul", "ol", "li", "blockquote"];
		//	Print the items in a list.
		foreach ( $messages_ordered as $message ) {
			//	The object of this *is* the message.
			$object = $message;

			//	Is this a Direct Messsage?
			$to = $object["to"];
			if ( $to[0] != "https://www.w3.org/ns/activitystreams#Public" ) {
				//	Don't display it to the public!
				continue;
			}
			
			//	Get basic details.
			$id = $object["id"];
			$published = $object["published"];

			//	HTML for who wrote this.
			$publishedHTML  = "<a href=\"{$id}\">{$published}</a>";
		
			//	For displaying the post's information.
			$timeHTML  = "<time datetime=\"{$published}\" class=\"u-url\" rel=\"bookmark\">{$publishedHTML}</time>";

			//	Get the actor who authored the message.
			$actor = $object["attributedTo"];
			
			//	Assume that what comes after the final `/` in the URl is their name.
			$actorArray    = explode( "/", $actor );
			$actorName     = end( $actorArray );
			
			//	Make i18n usernames readable and safe.
			$actorName = htmlspecialchars( rawurldecode( $actorName ) );
			$actorHTML = "<a href=\"$actor\">@{$actorName}</a>";

			//	Get the HTML content.
			$content = $message["content"];

			//	Sanitise the HTML.
			$content = strip_tags( $content, $allowed_elements );
			
			//	Add any images.
			if ( isset( $object["attachment"] ) ) {
				foreach ( $object["attachment"] as $attachment ) {
					//	Only use things which have a MIME Type set.
					if ( isset( $attachment["mediaType"] ) ) {
						$mediaURl = $attachment["url"];
						$mime = $attachment["mediaType"];
						//	Use the first half of the MIME Type.
						//	For example `image/png` or `video/mp4`
						$mediaType = explode( "/", $mime )[0];

						//	This only supports images, videos, and audios.
						if ( "image" == $mediaType ) {
							//	Get the alt text.
							isset( $attachment["name"] ) ? $alt = htmlspecialchars( $attachment["name"] ) : $alt = "";
							$content .= "<img src='{$mediaURl}' alt='{$alt}'>";
						} else if ( "video" == $mediaType ) {
							$content .= "<video controls><source src='{$mediaURl}' type='{$mime}'></video>";
						} else if ( "audio" == $mediaType ) {
							$content .= "<audio controls src='{$mediaURl}' type='{$mime}'></audio>";
						}
					}
				}
			}

			$verb = "posted";

			//	Deal with Content Warnings.
			if ( isset( $message["summary"] ) ) {
				$warning = $message["summary"];
				$content = "<details><summary>{$warning}</summary>{$content}</details>";
			}
	
			$messageHTML = "{$timeHTML} {$actorHTML} {$verb}: <blockquote class=\"e-content\">{$content}</blockquote>";
			//	Display the message.
			echo "<li><article class=\"h-entry\">{$messageHTML}</article><hr></li>\n";
		}
echo <<< HTML
			</ul>
		</main>
	</body>
</html>
HTML;
		die();
	}
	
	//	Send Endpoint:
	//	This takes the submitted message and checks the password is correct.
	//	It reads all the followers' data in `data/followers`.
	//	It builds a list of shared inboxes and unique inboxes.
	//	It sends the message to every server that is following this account.
	function send():null {
		global $password, $server, $username, $directories, $language;

		//	Does the posted password match the stored password?
		if ( !password_verify( $_POST["password"], $password ) ) {
			http_response_code( 401 );
			echo "Wrong password.";
			die();
		}
		
		//	Get the posted content.
		$content = $_POST["content"];
		//	Process the content into HTML to get hashtags etc.
		list( "HTML" => $content, "TagArray" => $tags ) = process_content( $content );

		//	Is this a reply?
		if ( isset( $_POST["inReplyTo"] ) && !is_null(Uri\Rfc3986\Uri::parse($_POST["inReplyTo"] ) ) ) {
			$inReplyTo = $_POST["inReplyTo"];
		} else {
			$inReplyTo = null;
		}

		//	Is this an update?
		$update  = isset( $_POST["guid"] )    ? $_POST["guid"]    : null;

		//	Is there a Content Warning?
		$summary = isset( $_POST["summary"] ) ? $_POST["summary"] : null;

		//	Is this a Direct Message?
		//	https://seb.jambor.dev/posts/understanding-activitypub/#direct-messages
		if ( isset( $_POST["DM"] ) ) {
			$dm_name = $_POST["DM"];
			$details = getUserDetails( $dm_name );
			$profileInbox = $details["inbox"];
			$to = $details["profile"];
			$cc = null;
			$tags[] = [ "type" => "Mention", "href" => $to, "name" => $dm_name ];
		} else {
			//	This is a public message
			$to = "https://www.w3.org/ns/activitystreams#Public";
			$cc = "https://{$server}/followers";
			$profileInbox = null;
		}

		//	Are there images attached?
		$attachment = [];
		foreach ( $_FILES as $file ) {
			//	Get information about the uploaded file.
			$filename = $file["tmp_name"];
			$mime = mime_content_type( $filename );
			$filetype  = explode( "/", $mime )[0];
			$file_ext  = explode( "/", $mime )[1];

			//	Files are stored according to their filetype + upload date + hash.
			$guid = uuid( $filename );

			//	Is this an image?
			if ( "image" == $filetype ) {
				//	Where to save it.
				$media_full_path = $directories["images"] . "/{$guid}.{$file_ext}";

				//	Get the dimensions.
				list( $width, $height ) = getimagesize( $filename );
	
				//	Move media to the correct location.
				move_uploaded_file( $filename, $media_full_path );
	
				//	Get the alt text.
				$alt = $file["name"];
	
				//	Build the attachment value for the post.
				$attachment[] = [
					"type"      => "Image",
					"mediaType" =>  $mime,
					"url"       => "https://{$server}/{$media_full_path}",
					"name"      =>  $alt,
					"width"     =>  $width,
					"height"    =>  $height
				];
			}

			//	Is this a video?
			if ( "video" == $filetype ) {
				//	Where to save it.
				$media_full_path = $directories["videos"] . "/{$guid}.{$file_ext}";

				//	Move media to the correct location.
				move_uploaded_file( $filename, $media_full_path );
	
				//	Get the alt text.
				$alt = $file["name"];
	
				//	Build the attachment value for the post.
				//	Note. No easy way to find dimensions or duration of video so ignored.
				$attachment[] = [
					"type"      => "Video",
					"mediaType" =>  $mime,
					"url"       => "https://{$server}/{$media_full_path}",
					"name"      =>  $alt
				];
			}

			//	Is this an audio?
			if ( "audio" == $filetype ) {
				//	Where to save it.
				$media_full_path = $directories["audios"] . "/{$guid}.{$file_ext}";

				//	Move media to the correct location.
				move_uploaded_file( $filename, $media_full_path );

				//	Get the alt text.
				$alt = $file["name"];

				//	Build the attachment value for the post.
				//	Note. No easy way to find duration of audio so ignored.
				$attachment[] = [
					"type"      => "Audio",
					"mediaType" =>  $mime,
					"url"       => "https://{$server}/{$media_full_path}",
					"name"      =>  $alt
				];
			}
		}

		//	Current time - ISO8601.
		$timestamp = date( "c" );

		//	Outgoing Message ID.
		//	Updates have their own ID, but the updated note retains its original ID.
		//	See https://shkspr.mobi/blog/2024/03/how-updates-work-in-activitypub-mastodon/
		$note_guid    = ( isset( $update ) ) ?   $update                      : uuid();
		$message_guid = ( isset( $update ) ) ? "{$note_guid}.json#" . uuid()  : $note_guid;

		//	Build the Note.
		//	`contentMap` is used to prevent unnecessary "translate this post" pop ups.
		$note = [
			"@context"     => [
				"https://www.w3.org/ns/activitystreams"
			],
			"id"           => "https://{$server}/posts/{$note_guid}.json",
			"type"         => "Note",
			"published"    =>  $timestamp,
			"attributedTo" => "https://{$server}/{$username}",
			"content"      =>  $content,
			"contentMap"   => [$language => $content],
			"to"           => [$to],
			"tag"          =>  $tags,
			"attachment"   =>  $attachment,
			"interactionPolicy" => [ "canQuote" => [ "automaticApproval" =>  "https://www.w3.org/ns/activitystreams#Public" ] ]
		];

		//	Add extra fields to the note as required.
		if ( isset( $inReplyTo ) ) {
			$note["inReplyTo"] = $inReplyTo;
		}
		if ( isset( $cc ) ) {
			$note["cc"] = [$cc];
		}
		if ( isset( $summary ) ) {
			$note["summary"] = $summary;
		}
		if ( isset( $update ) ) {
			$note["updated"] = $timestamp;
		}

		//	Updates have a different type.
		$type = ( isset( $update ) ) ? "Update" : "Create";

		//	Build the Message.
		$message = [
			"@context"  => "https://www.w3.org/ns/activitystreams",
			"id"        => "https://{$server}/posts/{$message_guid}",
			"type"      =>  $type,
			"actor"     => "https://{$server}/{$username}",
			"published" =>  $timestamp,
			"to"        => [$to],
			"object"    =>  $note
		];

		//	Add extra fields to the message as required.
		if ( isset( $cc ) ) {
			$message["cc"] = [$cc];
		}
		if ( isset( $update ) ) {
			$message["updated"] = $timestamp;
		}

		//	Save the permalink.
		$note_json = json_encode( $note );
		file_put_contents( $directories["posts"] . "/{$note_guid}.json", print_r( $note_json, true ) );

		//	Sending the messages can take a long time.
		//	Send the response first.
		header( "Location: https://{$server}/posts/{$note_guid}.json" );
		//	Fill the buffer to ensure the message can be flushed.
		echo str_repeat("😆", 4097);
		flush();
	
		//	Send the message to the Fediverse either publicly or privately.
		if ( $profileInbox ) {
			sendMessageToSingle( $profileInbox, $message );
		} else {
			//	Send to all the user's followers
			sendMessageToFollowers( $message );
		}
	
		die();
	}


	//	POST a signed message to a single inbox.
	//	Used for sending Accept messages to follow requests and Quotes.
	function sendMessageToSingle( string $inbox, $message ):bool {

		//	Which inbox is this going to?
		$inbox_host = Uri\Rfc3986\Uri::parse( $inbox )->getHost();
		$inbox_path = Uri\Rfc3986\Uri::parse( $inbox )->getPath();
		
		//	Generate the signed headers.
		$headers = generate_signed_headers( $message, $inbox_host, $inbox_path, "POST" );

		//	Create or retrieve a persistent cURL share handle set to share DNS lookups and connections.
		//	https://www.php.net/manual/en/curl.constants.php#constant.curl-share-setopt.constants
		$sh = curl_share_init_persistent(
			[CURL_LOCK_DATA_DNS,
			CURL_LOCK_DATA_CONNECT,
			CURL_LOCK_DATA_SSL_SESSION]
		);

		//	POST the message and header to the requester's inbox.
		$ch = curl_init( $inbox );
		curl_setopt( $ch, CURLOPT_SHARE, $sh );
		curl_setopt( $ch, CURLOPT_RETURNTRANSFER, true );
		curl_setopt( $ch, CURLOPT_CUSTOMREQUEST, "POST" );
		curl_setopt( $ch, CURLOPT_POSTFIELDS,     json_encode( $message ) );
		curl_setopt( $ch, CURLOPT_HTTPHEADER,     $headers );
		curl_setopt( $ch, CURLOPT_USERAGENT,      USERAGENT );
		$response = curl_exec( $ch );

		//	Check for errors.
		if( curl_errno( $ch ) ) {
			$error_message = curl_error( $ch ) . "\ninbox: {$inbox}\nmessage: " . json_encode( $message );
			save_log( "Error", $error_message );
			return false;
		}

		//	Save the log file.
		save_log( "Sent-{$inbox_host}", var_export( $headers, true ) . "\n" . json_encode( $message ) . "\n\n" . $response );
		return true;
	}

	//	POST a signed message to the inboxes of all followers.
	function sendMessageToFollowers( $message ):bool {
		global $directories;
		//	Read existing followers.
		$followers = glob( $directories["followers"] . "/" . "*.json" );
		
		//	Get all the inboxes.
		$inboxes = [];
		foreach ( $followers as $follower ) {
			//	Get the data about the follower.
			$follower_info = json_decode( file_get_contents( $follower ), true );

			//	Some servers have "Shared inboxes".
			//	If you have lots of followers on a single server, you only need to send the message once.
			if( isset( $follower_info["endpoints"]["sharedInbox"] ) ) {
				$sharedInbox = $follower_info["endpoints"]["sharedInbox"];
				if ( !in_array( needle: $sharedInbox, haystack: $inboxes ) ) {
					$inboxes[] = $sharedInbox;
				}
			} else {
				//	If not, use the individual inbox.
				$inbox = $follower_info["inbox"];
				if ( !in_array( needle: $inbox, haystack: $inboxes ) ) {
					$inboxes[] = $inbox;
				}
			}
		}

		//	Create or retrieve a persistent cURL share handle set to share DNS lookups and connections.
		//	https://www.php.net/manual/en/curl.constants.php#constant.curl-share-setopt.constants
		$sh = curl_share_init_persistent(
			[CURL_LOCK_DATA_DNS,
			CURL_LOCK_DATA_CONNECT,
			CURL_LOCK_DATA_SSL_SESSION]
		);

		//	Some instances of cURL won't work with large numbers of URls.
		//	This splits the requests into chunks.
		//	Larger numbers will send quicker, but lower numbers are more reliable.
		$batchSize = 15;
		$batches = array_chunk( $inboxes, $batchSize );

		foreach ( $batches as $batch ) {
			//	Prepare to use the multiple cURL handle.
			//	This makes it more efficient to send many simultaneous messages.
			$mh = curl_multi_init();

			//	Arrays to store individual responses.
			$responses = [];

			//	Loop through all the inboxes of the followers.
			//	Each server needs its own cURL handle.
			//	Each POST to an inbox needs to be signed separately.
			foreach ( $batch as $inbox ) {
				
				$inbox_host = Uri\Rfc3986\Uri::parse( $inbox )->getHost();
				$inbox_path = Uri\Rfc3986\Uri::parse( $inbox )->getPath();
		
				//	Generate the signed headers.
				$headers = generate_signed_headers( $message, $inbox_host, $inbox_path, "POST" );

				//	Save a record of what will be sent.
				save_log( "Sent-{$inbox_host}", var_export( $headers, true ) . "\n" . json_encode( $message )  );
				
				//	POST the message and header to the requester's inbox.
				$ch = curl_init( $inbox );
				curl_setopt( $ch, CURLOPT_SHARE, $sh );
				curl_setopt( $ch, CURLOPT_RETURNTRANSFER, true );
				curl_setopt( $ch, CURLOPT_HEADER,         true );	//	See whether the request was successful.
				curl_setopt( $ch, CURLOPT_CUSTOMREQUEST, "POST" );
				curl_setopt( $ch, CURLOPT_POSTFIELDS,     json_encode( $message ) );
				curl_setopt( $ch, CURLOPT_HTTPHEADER,     $headers );
				curl_setopt( $ch, CURLOPT_USERAGENT,      USERAGENT );

				//	Add the handle to the multi-handle.
				curl_multi_add_handle( $mh, $ch );
			}

			//	Execute the multi-handle.
			do {
				$status = curl_multi_exec( $mh, $active );

				//	Use curl_multi_info_read to see completed requests.
				while ( $info = curl_multi_info_read( $mh ) ) {
					//	Get the handle of the completed request.
					$ch = $info["handle"];

					//	Store the response for this handle.
					//	Use the URL as the array key.
					$responses[ curl_getinfo( $ch, CURLINFO_EFFECTIVE_URL ) ] = http_headers_to_array( curl_multi_getcontent( $ch ) );

					//	Remove and close the handle.
					curl_multi_remove_handle( $mh, $ch );
				}

				if ( $active ) {
					curl_multi_select( $mh );
				}
			} while ( $active && $status == CURLM_OK );

			//	Close the multi-handle.
			curl_multi_close( $mh );

			//	Save what happened in each batch.
			save_log( "Responses", json_encode( $responses, JSON_PRETTY_PRINT ) );
		}
		return true;
	}

	//	Content can be plain text.
	//	To add clickable links and hashtags, it needs to be turned into HTML.
	//	Tags are also included separately in the note.
	function process_content( string $content ):array {
		global $server;

		//	Convert any URls into hyperlinks.
		$link_pattern = '/\bhttps?:\/\/\S+/iu';	//	Sloppy regex.
		$replacement = function ( $match ) {
			$url = htmlspecialchars( $match[0], ENT_QUOTES, "UTF-8" );
			return "<a href=\"$url\">$url</a>";
		};
		$content = preg_replace_callback( $link_pattern, $replacement, $content );

		//	Get any hashtags.
		$hashtags = [];
		$hashtag_pattern = '/(?:^|\s)\#(\w+)/';	//	Beginning of string, or whitespace, followed by `#`.
		preg_match_all( $hashtag_pattern, $content, $hashtag_matches );
		foreach ( $hashtag_matches[1] as $match ) {
			$hashtags[] = $match;
		}

		//	Build the tag value for the note object.
		$tags = [];
		foreach ( $hashtags as $hashtag ) {
			$tags[] = [
				"type" => "Hashtag",
				"name" => "#{$hashtag}",
			];
		}

		//	Add HTML links for hashtags into the text.
		//	Todo: Make these links do something.
		$content = preg_replace(
			$hashtag_pattern,
			" <a href='https://{$server}/tag/$1'>#$1</a>",
			$content
		);

		//	Detect user mentions.
		$usernames = [];
		$usernames_pattern = '/@(\S+)@(\S+)/'; //	This is a *very* sloppy regex.
		preg_match_all( $usernames_pattern, $content, $usernames_matches );
		foreach ( $usernames_matches[0] as $match ) {
			$usernames[] = $match;
		}

		//	Build the mentions value for the note object.
		//	This goes in the generic "tag" property.
		//	TODO: Add this to the CC field & appropriate inbox.
		foreach ( $usernames as $username ) {
			list( , $user, $domain ) = explode( "@", $username );
			$tags[] = [
				"type" => "Mention",
				"href" => "https://{$domain}/@{$user}",
				"name" =>  $username
			];

			//	Add HTML links to usernames.
			$username_link = "<a href=\"https://{$domain}/@{$user}\">$username</a>";
			$content = str_replace( $username, $username_link, $content );
		}

		//	Create HTML breaks from carriage returns and line breaks.
		$linebreak_patterns = [ "\r\n", "\r", "\n" ]; //	Variations of line breaks found in raw text.
		$content = str_replace( $linebreak_patterns, "<br/>", $content );
		
		//	Build the content.
		$content = "<p>{$content}</p>";

		return [
			"HTML"     => $content,
			"TagArray" => $tags
		];
	}

	//	When given the URl of a post, this looks up the post, finds the user, then returns their inbox or shared inbox.
	function getInboxFromMessageURl( string $url ):string|null {
		
		//	Get details about the message.
		$messageData = getDataFromURl( $url );

		//	The author is the user who the message is attributed to.
		if ( isset ( $messageData["attributedTo"] ) && !is_null( Uri\Rfc3986\Uri::parse( $messageData["attributedTo"] ) ) ) {
			$profileData = getDataFromURl( $messageData["attributedTo"] );
		} else {
			return null;
		}
		
		//	Get the shared inbox or personal inbox.
		if( isset( $profileData["endpoints"]["sharedInbox"] ) ) {
			$inbox = $profileData["endpoints"]["sharedInbox"];
		} else {
			//	If not, use the individual inbox.
			$inbox = $profileData["inbox"];
		}

		//	Return the destination inbox if it is valid.
		if ( !is_null( Uri\Rfc3986\Uri::parse($inbox ) ) ) {
			return $inbox;
		} else {
			return null;
		}
	}

	//	GET a request to a URl and returns structured data.
	function getDataFromURl ( string $url ):array {
		//	Check this is a valid https address.
		if(
			( Uri\Rfc3986\Uri::parse( $url ) == null ) ||
			( Uri\Rfc3986\Uri::parse( $url )->getScheme() != "https" )
		) {
			http_response_code( 400 );
			die();
		}

		//	Split the URl.
		$url_host  = Uri\Rfc3986\Uri::parse( $url )->getHost();
		$url_path  = Uri\Rfc3986\Uri::parse( $url )->getPath();
		
		//	Generate signed headers for this request.
		$headers  = generate_signed_headers( null, $url_host, $url_path, "GET" );

		//	Create or retrieve a persistent cURL share handle set to share DNS lookups and connections.
		//	https://www.php.net/manual/en/curl.constants.php#constant.curl-share-setopt.constants
		$sh = curl_share_init_persistent(
			[CURL_LOCK_DATA_DNS,
			CURL_LOCK_DATA_CONNECT,
			CURL_LOCK_DATA_SSL_SESSION]
		);

		//	Set cURL options.
		$ch = curl_init( $url );
		curl_setopt( $ch, CURLOPT_SHARE,          $sh );
		curl_setopt( $ch, CURLOPT_RETURNTRANSFER, true );
		curl_setopt( $ch, CURLOPT_FOLLOWLOCATION, true );
		curl_setopt( $ch, CURLOPT_HTTPHEADER,     $headers );
		curl_setopt( $ch, CURLOPT_USERAGENT,      USERAGENT );

		//	Execute the cURL session.
		$urlJSON = curl_exec( $ch );

		$status_code = curl_getinfo( $ch, CURLINFO_RESPONSE_CODE );

		//	Check for errors.
		if ( curl_errno( $ch ) || $status_code == 404 || $urlJSON == null ) {
			//	Handle cURL error.
			$error_message = curl_error( $ch ) . "\n".
				"Status: {$status_code}\n".
				"URl: {$url}\n" .
				"Headers: " . json_encode( $headers );
			save_log( "Error", $error_message );
			//	Return an OK message.
			//	This stops some servers from bombarding us with repeated messages.
			http_response_code( 200 );
			die();
		}

		return json_decode( $urlJSON, true );
	}

	//	The Outbox contains a date-ordered list (newest first) of all the user's posts.
	//	This is optional.
	//	https://w3c.github.io/activitypub/#outbox
	function outbox():null {
		global $server, $username, $directories;

		//	Messages cannot be posted here.
		if ( $_SERVER["REQUEST_METHOD"] === "POST" ) {
			http_response_code( 401 );
			die();
		}

		//	Get all posts.
		$posts = array_reverse( glob( $directories["posts"] . "/" . "*.json" ) );
		//	Number of posts.
		$totalItems = count( $posts );
		//	Create an ordered list.
		$orderedItems = [];
		foreach ( $posts as $post ) {
			$postData = json_decode( file_get_contents( $post ), true );
			$orderedItems[] = [
				"id"        => "https://{$server}/outbox/?{$post}",
				"type"      => "Create",
				"published" => $postData["published"],
				"actor"     => "https://{$server}/{$username}",
				"to"        => ["https://www.w3.org/ns/activitystreams#Public"],
				"cc"        => ["https://{$server}/followers"],
				"interactionPolicy" => [
					"canQuote" => [
						"automaticApproval" => "https://www.w3.org/ns/activitystreams#Public",
						"always"            => "https://www.w3.org/ns/activitystreams#Public"
					]
				],
				"object" => $postData
			];
		}

		//	Create User's outbox.
		$outbox = [
			"@context"     => "https://www.w3.org/ns/activitystreams",
			"id"           => "https://{$server}/outbox",
			"type"         => "OrderedCollection",
			"totalItems"   =>  $totalItems,
			"summary"      => "All the user's posts",
			"orderedItems" =>  $orderedItems
		];

		//	Render the page.
		header( "Content-Type: application/activity+json" );
		echo json_encode( $outbox );
		die();
	}

	//	Verify the signature sent with the message.
	//	This is optional.
	//	It is *very* confusing!
	//	https://swicg.github.io/activitypub-http-signature/
	function verifyHTTPSignature():bool|null {
		global $input, $body;

		//	What type of message is this?
		//	Used in the log filename.
		$type = urlencode( $body["type"] );
		
		//	Get the headers send with the request.
		$headers = getallheaders();
		//	Ensure the header keys match the format expected by the signature
		$headers = array_change_key_case( $headers, CASE_LOWER );

		//	Validate the timestamp.
		//	7.2.4 of https://datatracker.ietf.org/doc/rfc9421/
		if ( !isset( $headers["date"] ) ) {
			//	No date set.
			//	Filename for the log.
			$filename  = "{$type}.Signature.Date_Failure";

			//	Save headers and request data to the timestamped file in the logs directory.
			$message =  "Original Body:\n"    . print_r( $body, true )       . "\n\n" .
			            "Original Headers:\n" . print_r( $headers, true )    . "\n\n";

			save_log( $filename, $message );
			return null;
		}
		$dateHeader = $headers["date"];
		$headerDatetime  = DateTime::createFromFormat( 'D, d M Y H:i:s T', $dateHeader );
		$currentDatetime = new DateTime();

		//	First, check if the message was sent no more than ± 1 hour.
		//	https://github.com/mastodon/mastodon/blob/82c2af0356ff888e9665b5b08fda58c7722be637/app/controllers/concerns/signature_verification.rb#L11
		//	Calculate the time difference in seconds.
		$timeDifference = abs( $currentDatetime->getTimestamp() - $headerDatetime->getTimestamp() );
		if ( $timeDifference > 3600 ) {
			//	Write a log detailing the error.
			//	Filename for the log.
			$filename  = "{$type}.Signature.Delay_Failure";

			//	Save headers and request data to the timestamped file in the logs directory.
			$message =
				"Header Date:\n"      . print_r( $dateHeader, true ) . "\n" .
				"Server Date:\n"      . print_r( $currentDatetime->format( 'D, d M Y H:i:s T' ), true ) ."\n" .
				"Original Body:\n"    . print_r( $body, true )       . "\n\n" .
				"Original Headers:\n" . print_r( $headers, true )    . "\n\n";
			save_log( $filename, $message );
			return false;
		}

		//	Is there a significant difference between the Date header and the published timestamp?
		//	Two minutes chosen because Friendica is frequently more than a minute skewed.
		$published = $body["published"];
		$publishedDatetime = new DateTime( $published );
		//	Calculate the time difference in seconds.
		$timeDifference = abs( $publishedDatetime->getTimestamp() - $headerDatetime->getTimestamp() );
		if ( $timeDifference > 120 ) {
			//	Write a log detailing the error.
			//	Filename for the log.
			$filename  = "{$type}.Signature.Time_Failure";

			//	Save headers and request data to the timestamped file in the logs directory.
			$message =
				"Header Date:\n"      . print_r( $dateHeader, true ) . "\n" .
				"Published Date:\n"   . print_r( $publishedDatetime->format( 'D, d M Y H:i:s T' ), true ) ."\n" .
				"Original Body:\n"    . print_r( $body, true )       . "\n\n" .
				"Original Headers:\n" . print_r( $headers, true )    . "\n\n";
			
			save_log( $filename, $message );
			return false;
		}

		//	Validate the Digest.
		//	It is the hash of the raw input string, in binary, encoded as base64.
		$digestString = $headers["digest"];

		//	Usually in the form `SHA-256=abc…123=`
		//	The Base64 encoding may have multiple `=` at the end. So split this at the first `=`
		$digestData = explode( separator: "=", string: $digestString, limit: 2 );
		$digestAlgorithm = $digestData[0];
		$digestHash = $digestData[1];

		//	There might be many different hashing algorithms.
		//	TODO: Find a way to transform these automatically.
		//	See https://github.com/superseriousbusiness/gotosocial/issues/1186#issuecomment-1976166659 and https://github.com/snarfed/bridgy-fed/issues/430 for hs2019
		if ( "SHA-256" == $digestAlgorithm || "hs2019" == $digestAlgorithm ) {
			$digestAlgorithm = "sha256";
		} else if ( "SHA-512" == $digestAlgorithm ) {
			$digestAlgorithm = "sha512";
		}

		//	Manually calculate the digest based on the data sent.
		$digestCalculated = base64_encode( hash( algo: $digestAlgorithm, data: $input, binary: true ) );

		//	Does our calculation match what was sent?
		if ( !( $digestCalculated == $digestHash ) ) {
			//	Write a log detailing the error
			$filename  = "{$type}.Signature.Digest_Failure";

			//	Save headers and request data to the timestamped file in the logs directory.
			$message =
				"Original Input:\n"    . print_r( $input, true )    . "\n" .
				"Original Digest:\n"   . print_r( $digestString, true ) . "\n" .
				"Calculated Digest:\n" . print_r( $digestCalculated, true ) . "\n";

			save_log( $filename, $message );
			return false;
		}

		//	Examine the signature.
		$signatureHeader = $headers["signature"];

		//	Extract key information from the Signature header.
		$signatureParts = [];
		//	Converts 'a=b,c=d e f' into ["a"=>"b", "c"=>"d e f"]
		               // word="text"
		preg_match_all('/(\w+)="([^"]+)"/', $signatureHeader, $matches);
		foreach ( $matches[1] as $index => $key ) {
			$signatureParts[$key] = $matches[2][$index];
		}

		//	Manually reconstruct the header string.
		$signatureHeaders = explode(" ", $signatureParts["headers"] );
		$signatureString = "";
		foreach ( $signatureHeaders as $signatureHeader ) {
			if ( "(request-target)" == $signatureHeader ) {
				$method = strtolower( $_SERVER["REQUEST_METHOD"] );
				$target =             $_SERVER["REQUEST_URI"];
				$signatureString .= "(request-target): {$method} {$target}\n";
			} else if ( "host" == $signatureHeader ) {
				$host = strtolower( $_SERVER["HTTP_HOST"] );
				$signatureString .= "host: {$host}\n";
			} else {
				$signatureString .= "{$signatureHeader}: " . $headers[$signatureHeader] . "\n";
			}
		}

		//	Remove trailing newlines.
		$signatureString = trim( $signatureString );

		//	Get the Public Key.
		//	The link to the key *might* be sent with the body, but is *always* sent in the Signature header.
		$publicKeyURL = $signatureParts["keyId"];

		//	This is usually in the form `https://example.com/user/username#main-key`
		//	This is to differentiate if the user has multiple keys.
		//	TODO: Check the actual key!
		$userData  = getDataFromURl( $publicKeyURL );
		$publicKey = $userData["publicKey"]["publicKeyPem"];

		//	Check that the actor's key is the same as the key used to sign the message.
		//	Get the actor's public key.
		$actorData = getDataFromURl( $body["actor"] );
		$actorPublicKey = $actorData["publicKey"]["publicKeyPem"];

		if ( $publicKey != $actorPublicKey ) {
			//	Filename for the log.
			$filename  = "{$type}.Signature.Mismatch_Failure";

			//	Save headers and request data to the timestamped file in the logs directory.
			$message =
				"Original Body:\n"     . print_r( $body, true )             . "\n\n" .
				"Original Headers:\n"  . print_r( $headers, true )          . "\n\n" .
				"Signature Headers:\n" . print_r( $signatureHeaders, true ) . "\n\n" .
				"publicKeyURL:\n"      . print_r( $publicKeyURL, true )     . "\n\n" .
				"publicKey:\n"         . print_r( $publicKey, true )        . "\n\n" .
				"actorPublicKey:\n"    . print_r( $actorPublicKey, true )   . "\n";

			save_log( $filename, $message );
			return false;
		}
		
		//	Get the remaining parts.
		$signature = base64_decode( $signatureParts["signature"] );
		$algorithm = $signatureParts["algorithm"];

		//	There might be many different signing algorithms.
		//	TODO: Find a way to transform these automatically.
		//	See https://github.com/superseriousbusiness/gotosocial/issues/1186#issuecomment-1976166659 and https://github.com/snarfed/bridgy-fed/issues/430 for hs2019
		if ( "hs2019" == $algorithm ) {
			$algorithm = "sha256";
		}

		//	Finally! Calculate whether the signature is valid.
		//	Returns 1 if verified, 0 if not, false or -1 if an error occurred.
		$verified = openssl_verify(
			data:       $signatureString,
			signature:  $signature,
			public_key: $publicKey,
			algorithm:  $algorithm
		);

		//	Convert the result to boolean.
		if ( $verified === 1 ) {
			$verified = true;
		} elseif ( $verified === 0 ) {
			$verified = false;
		} else {
			$verified = null;
		}
	
		//	Filename for the log.
		$filename  = "{$type}.Signature.". json_encode( $verified );

		//	Save headers and request data to the timestamped file in the logs directory
		$message =
			"Original Body:\n"              . print_r( $body, true )             . "\n\n" .
			"Original Headers:\n"           . print_r( $headers, true )          . "\n\n" .
			"Signature Headers:\n"          . print_r( $signatureHeaders, true ) . "\n\n" .
			"Calculated signatureString:\n" . print_r( $signatureString, true )  . "\n\n" .
			"Calculated algorithm:\n"       . print_r( $algorithm, true )        . "\n\n" .
			"publicKeyURL:\n"               . print_r( $publicKeyURL, true )     . "\n\n" .
			"publicKey:\n"                  . print_r( $publicKey, true )        . "\n\n" .
			"actorPublicKey:\n"             . print_r( $actorPublicKey, true )   . "\n";
		save_log( $filename, $message );

		//	Return the boolean of whether this HTTP Signature was verified.
		return $verified;
	}

	//	The NodeInfo Protocol is used to identify servers.
	//	It is looked up with `example.com/.well-known/nodeinfo`
	//	See https://nodeinfo.diaspora.software/
	function wk_nodeinfo():null {
		global $server;

		$nodeinfo = [
			"links" => [
				[
					 "rel" => "self",
					"type" => "http://nodeinfo.diaspora.software/ns/schema/2.1",
					"href" => "https://{$server}/nodeinfo/2.1"
				]
			]
				];
		header( "Content-Type: application/json" );
		echo json_encode( $nodeinfo );
		die();
	}

	//	The NodeInfo Protocol is used to identify servers.
	//	It is looked up with `example.com/.well-known/nodeinfo` which points to this resource
	//	See http://nodeinfo.diaspora.software/docson/index.html#/ns/schema/2.0#$$expand
	function nodeinfo():null {
		global $directories;

		//	Get all posts.
		$posts =  glob( $directories["posts"] . "/" . "*.json") ;
		//	Number of posts.
		$totalItems = count( $posts );

		$nodeinfo = [
			"version" => "2.1",	//	Version of the schema, not the software.
			"software" => [
				"name"       => "Single File ActivityPub Server in PHP",
				"version"    => "0.000000001",
				"repository" => "https://gitlab.com/edent/activity-bot/"
			],
			"protocols" => ["activitypub"],
			"services" => [
				"inbound"  => [],
				"outbound" => []
			],
			"openRegistrations" => false,
			"usage" => [
				"users" => [
					"total" => 1
				],
				"localPosts" => $totalItems
			],
			"metadata"=> [
				"nodeName" => "activitypub-single-php-file",
				"nodeDescription" => "This is a single PHP file which acts as an extremely basic ActivityPub server.",
				"spdx" => "AGPL-3.0-or-later"
			]
		];
		header( "Content-Type: application/json" );
		echo json_encode( $nodeinfo );
		die();
	}

	//	Set the username for BSky accounts.
	//	It is looked up with `example.com/.well-known/atproto-did`
	//	See https://atproto.com/specs/handle#handle-resolution
	function atproto():null {
		global $atproto;
		header( "Content-Type:text/plain" );
		echo $atproto;
		die();
	}

	//	Perform the Undo action requested.
	function undo( $message ):null {
		global $directories;

		//	Get some basic data.
		$type = $message["type"];
		$id   = $message["id"];

		//	The thing being undone.
		$object = $message["object"];

		//	Does the thing being undone have its own ID?
		if ( isset( $object["id"] ) ) {
			$object_id   = $object["id"];
		} else {
			$object_id = $id;
		}
		
		//	Does the thing being undone have its own Type?
		if ( isset( $object["type"] ) ) {
			$object_type   = $object["type"];
		} else {
			$object_type = $type;
		}

		//	Inbox items are stored as the hash of the original ID.
		$object_id_hash = hash( "sha256", $object_id );
		
		//	Find all the inbox messages which have that ID.
		$inbox_files = glob( $directories["inbox"] . "/" . "*.json" );
		foreach ( $inbox_files as $inbox_file ) {
			//	Filenames are `data/inbox/[date]-[SHA256 hash0].[Type].json
			//	Find the position of the first hyphen and the first dot.
			$hyphenPosition = strpos( haystack: $inbox_file, needle: '-' );
			$dotPosition    = strpos( haystack: $inbox_file, needle: '.' );
			
			if ( $hyphenPosition !== false && $dotPosition !== false ) {
				//	Extract the text between the hyphen and the first dot.
				$file_id_hash = substr( $inbox_file, $hyphenPosition + 1, $dotPosition - $hyphenPosition - 1);
			} else {
				//	Ignore the file and move to the next.
				continue;
			}

			//	If this has the same hash as the item being undone.
			if ( $object_id_hash == $file_id_hash ) {
				//	Delete the file.
				unlink( $inbox_file );

				//	If this was the undoing of a follow request, remove the external user from followers 😢
				if ( "Follow" == $object_type ) {
					$actor = $object["actor"];
					$follower_filename = urlencode( $actor );
					unlink( $directories["followers"] . "/{$follower_filename}.json" );
				}
				//	Stop looping.
				break;
			}
		}
		return null;
	}

	//	Accept the request to quote.
	//	https://codeberg.org/fediverse/fep/src/branch/main/fep/044f/fep-044f.md
	function quoteAccept( $message ):null {
		global $server, $username, $directories;

		//	Get some basic data.
		$id   = $message["id"];
		$to   = $message["actor"];

		//	The thing being accepted.
		$object = $message["object"];

		//	The ID of the Instrument.
		$quoter_post_id = $message["instrument"]["id"];

		//	Create a UUID for the approval stamp request.
		$stamp_guid = uuid();

		//	Create a UUID for the approval quote request.
		$guid = uuid();

		//	Create the approval stamp.
		$stamp = [
			"@context" => [
				"https://www.w3.org/ns/activitystreams",
				[
					"gts"                => "https://gotosocial.org/ns#",
					"QuoteAuthorization" => [
						"@id"   => "https://w3id.org/fep/044f#QuoteAuthorization",
						"@type" => "@id"
					],
					"interactingObject"  => [
						"@id"   => "gts:interactingObject",
					],
					"interactionTarget"  => [
						"@id"   => "gts:interactionTarget",
					]
				]
			],
			"id"                => "https://{$server}/" . $directories["quotes"] . "/{$stamp_guid}.json",
			"type"              => "QuoteAuthorization",
			"attributedTo"      => "https://{$server}/{$username}",
			"interactingObject" =>  $quoter_post_id,
			"interactionTarget" =>  $object
		];

		//	Save the stamp
		file_put_contents( $directories["quotes"] . "/{$stamp_guid}.json", json_encode( $stamp ) );

		//	Create the Accept message to be sent to the quoter.
		$message = [
			"@context" => [
				"https://www.w3.org/ns/activitystreams",
				[ "QuoteRequest" => "https://w3id.org/fep/044f#QuoteRequest" ]
			],
			"type"    => "Accept",
			"to"      =>  $to,
			"id"      => "https://{$server}/" . $directories["quotes"] . "/{$guid}.json",
			"actor"   => "https://{$server}/{$username}",
			"object"  => [
				"type"       => "QuoteRequest",
				"id"         =>  $id,
				"actor"      =>  $to,
				"object"     =>  $object,
				"instrument" =>  $quoter_post_id,
			],
			"result" => "https://{$server}/" . $directories["quotes"] . "/{$stamp_guid}.json"
		];
		//	Save the message.
		file_put_contents( $directories["quotes"] . "/{$guid}.json", json_encode( $message ) );

		//	Get the actor's profile as JSON.
		$quoter_actor_details = getDataFromURl( $to );
		
		//	Get the new quoter's Inbox.
		$quoter_inbox = $quoter_actor_details["inbox"];

		//	Sign & send the request to the quoter's server.
		sendMessageToSingle( $quoter_inbox, $message );

		return null;
	}

	//	Turn @user@example.com into
	//	Profile: https://example.com/users/user
	//	Inbox: https://example.com/system/SharedInbox
	function getUserDetails( string $username ):array {

		//	Split the user (@user@example.com) into username and server.
		list( , $follow_name, $follow_server ) = explode( "@", $username );

		//	Get the Webfinger.
		//	This request does not always need to be signed, but safest to do so anyway.
		$webfingerURl  = "https://{$follow_server}/.well-known/webfinger?resource=acct:{$follow_name}@{$follow_server}";
		$webfinger = getDataFromURl( $webfingerURl );

		//	Get the link to the user.
		//	The WebFinger *may* contain a link to the user's Inbox or Shared Inbox.
		$profileInbox = null;
		$profileURl   = null;
		foreach( $webfinger["links"] as $link ) {
			if ( "inbox" == $link["rel"] ) {
				$profileInbox = $link["href"];
			}
			if ( "sharedInbox" == $link["rel"] ) {
				$profileInbox = $link["href"];
			}
			if ( "self" == $link["rel"] ) {
				$profileURl = $link["href"];
			}
		}

		//	Get the user's details.
		$profileData = getDataFromURl( $profileURl );

		//	No inbox found directly?
		//	Try looking it up in the profile.
		if ( !isset( $profileInbox ) ) {
			//	No inbox and no profile? Something has gone wrong!
			if ( !isset( $profileURl ) ) {
				http_response_code( 500 );
				echo "No profile" . print_r( $webfinger, true );
				die();
			}

			//	Get the user's inbox.
			$profileInbox = $profileData["inbox"];
		}

		return [
			"profile" => $profileURl,
			"inbox"   => $profileInbox
		];

	}

	//	This receives a request to do something with an external user.
	//	First it looks up the external user's details.
	//	Then it sends a follow / unfollow / block / unblock request.
	//	If the follow request is accepted, it saves the details in `data/following/` as a JSON file.
	function action_users():null {
		global $password, $server, $username, $directories;

		//	Does the POSTed password match the stored password?
		if ( !password_verify( $_POST["password"], $password ) ) {
			http_response_code( 401 );
			echo "Wrong Password!";
			die();
		}

		//	Get the POSTed content.
		$user   = $_POST["user"];
		$action = $_POST["action"];

		//	Is this a valid action?
		if ( match( $action ) {
			"Follow", "Unfollow", "Block", "Unblock" => false,
			default => true,
		} ) {
			//	Discard it, no further processing.
			http_response_code( 500 );
			echo "{$action} not supported";
			die();
		}

		//	Get the user's details.
		$details = getUserDetails( $user );
		$profileInbox = $details["inbox"];
		$profileURl   = $details["profile"];

		//	Create a UUID for the returned message.
		$guid = uuid();

		//	Different user actions have subtly different messages to send.
		if ( "Follow" == $action ) {
			$message = [
				"@context" => "https://www.w3.org/ns/activitystreams",
				"id"       => "https://{$server}/{$guid}",
				"type"     => "Follow",
				"actor"    => "https://{$server}/{$username}",
				"object"   => $profileURl
			];
		} else if ( "Unfollow" == $action ) {
			$message = [
				"@context" => "https://www.w3.org/ns/activitystreams",
				"id"       => "https://{$server}/{$guid}",
				"type"     => "Undo",
				"actor"    => "https://{$server}/{$username}",
				"object"   => [
					//"id" => null,	//	Should be the original ID if possible, but not necessary https://www.w3.org/wiki/ActivityPub/Primer/Referring_to_activities
					"type" => "Follow",
					"actor" => "https://{$server}/{$username}",
					"object" => $profileURl
				]
			];
		} else if ( "Block" == $action ) {
			$message = [
				"@context" => "https://www.w3.org/ns/activitystreams",
				"id"       => "https://{$server}/{$guid}",
				"type"     => "Block",
				"actor"    => "https://{$server}/{$username}",
				"object"   =>  $profileURl,
				"to"       =>  $profileURl
			];
		} else if ( "Unblock" == $action ) {
			$message = [
				"@context" => "https://www.w3.org/ns/activitystreams",
				"id"       => "https://{$server}/{$guid}",
				"type"     => "Undo",
				"actor"    => "https://{$server}/{$username}",
				"object"   => [
					//"id" => null,	//	Should be the original ID if possible, but not necessary https://www.w3.org/wiki/ActivityPub/Primer/Referring_to_activities
					"type" => "Block",
					"actor" => "https://{$server}/{$username}",
					"object" => $profileURl
				]
			];
		} else {
			//	Unknown message type.
			die();
		}

		//	Sign & send the request.
		sendMessageToSingle( $profileInbox, $message );

		//	TODO: unfollow should delete the relevant file.
		if ( "Follow" == $action ) {
			//	Get the user's details.
			$profileData = getDataFromURl( $profileURl );

			//	Save the user's details.
			$following_filename = urlencode( $profileURl );
			file_put_contents( $directories["following"] . "/{$following_filename}.json", json_encode( $profileData ) );

			//	Render the JSON so the user can see the POST has worked.
			header( "Location: https://{$server}/data/following/" . urlencode( $following_filename ) . ".json" );
		} else if ( "Block" == $action || "Unfollow" == $action ) {
			//	Delete the user if they exist in the following directory.
			$following_filename = urlencode( $profileURl );
			unlink( $directories["following"] . "/{$following_filename}.json" );

			//	Let the user know it worked.
			http_response_code( 200 );
			echo "{$user} {$action}ed!";
		} else if ( "Unblock" == $action ) {
			//	Let the user know it worked.
			http_response_code( 200 );
			echo "{$user} {$action}ed!";
		}
		die();
	}

	//	This receives a request to delete a previously sent message.
	//	It takes the GUID and deletes the JSON file from disk.
	//	Then it broadcasts a delete message.
	//	It will also delete images and other attached media.
	function action_delete():null {
		global $password, $server, $username, $directories;

		//	Does the POSTed password match the stored password?
		if ( !password_verify( $_POST["password"], $password ) ) {
			http_response_code( 401 );
			echo "Wrong Password!";
			die();
		}

		//	Get the POSTed content.
		$guid   = $_POST["guid"];

		//	Post ID
		$id = "https://{$server}/posts/{$guid}.json";

		//	What file is being deleted?
		$filename = $directories["posts"] . "/{$guid}.json";

		//	Get details about the post.
		$details = json_decode( file_get_contents( $filename ), true );
		$published = $details["published"];

		//	When was this deleted?
		$deletedDate = date( "c" );

		//	Does it exist?
		if ( file_exists( $filename ) ) {
			//	Delete the file from the server.
			unlink( $filename );
			
			//	Are there any attachments which need to be deleted?
			if ( isset($details["attachment"] ) ) {
				foreach ( $details["attachment"] as $attachment ) {
					$attachmentURl  = $attachment["url"];
					$attachmentPath = str_replace( search: "https://{$server}/", replace: "", subject: $attachmentURl );
					unlink( $attachmentPath );
				}
			}

			//	Replace the deleted file with a tombstone.
			//	https://www.w3.org/TR/activitypub/#x6-4-delete-activity
			$tombstone = [
				"@context"  => "https://www.w3.org/ns/activitystreams",
				"id"        =>  $id,
				"type"      => "Tombstone",
				"published" =>  $published,
				"updated"   =>  $deletedDate,
				"deleted"   =>  $deletedDate
			];

			//	Save the message.
			file_put_contents( $filename, json_encode( $tombstone ) );

			//	Construct the Delete message.
			//	See examples at https://github.com/boyter/activitypub/blob/main/delete-post.md
			$message = [
				"@context"  => "https://www.w3.org/ns/activitystreams",
				"actor"     => "https://{$server}/{$username}",
				"id"        =>  $id,
				"object"    =>  $id,
				"published" =>  $deletedDate,
				"to"        => "https://www.w3.org/ns/activitystreams#Public",
				"type"      => "Delete"
			];

			//	Send the message.
			sendMessageToFollowers( $message );
			http_response_code( 202 );
			echo "Deletion sent.";
			die();
		} else {
			http_response_code( 404 );
			echo "ID not found!";
			die();
		}
	}

	//	A basic logging function.
	function save_log( string $type, $message ):null {
		global $directories;

		//	UUIDs that this server *saves* will be [timestamp]-[type]
		//	6e779797e49e7a-Error.txt

		//	Hex representation of the high-precision timestamp.
		$filename = sprintf( "%14x", hrtime(true) ) . "-" . $type;

		//	Save the log.
		file_put_contents(
			$directories["logs"] . "/{$filename}.txt",
			$message
		);

		//	Delete any excess logs.
		prune_logs( $directories["logs"], "*.txt" );

		return null;
	}

	//	It is easier to work with HTTP headers as arrays.
	function http_headers_to_array( string $content ):array {
		$headers = [];

		//	Split by newline.
		$lines = explode( "\r\n", trim( $content ));
		
		foreach ( $lines as $line ) {
			//	HTTP status line doesn't have a colon.
			if ( stripos( $line, "HTTP/" ) === 0) {
				$headers["Status"] = $line;
			} else {
				$parts = explode( ":", $line, 2 );
				if ( count( $parts ) == 2) {
					$headers[trim( $parts[0] )] = trim( $parts[1] );
				}
			}
		}
		return $headers;
	}

	//	ActivityPub is a *very* "chatty" protocol.
	//	While the log files are small, there can be many of them.
	//	This deletes older log files.
	function prune_logs( string $directory, string $filetype="*.*" ):null {
		global $maxLogs;

		$maxLogs = intval( $maxLogs );
		//	Do we need to delete some files?
		if ( $maxLogs > 0 ) {
			//	Get all the txt files in the logs directory.
			$allFiles = [];
			foreach( glob( $directory . "/" . $filetype ) as $file ) {
				                // Time             // Name
				$allFiles[] = [ filemtime( $file ), $file ];
			}
			//	How many are there?
			$totalFiles = count( $allFiles );
			//	If there are more than the maximum:
			if ( $totalFiles > $maxLogs ) {
				//	Sort by oldest first
				usort( $allFiles, function( $a, $b ) {  return $a[0] - $b[0]; } );
				//	Remove the oldest files from the array.
				array_splice( $allFiles, $totalFiles - $maxLogs );
				//	Delete all the old files.
				foreach ( $allFiles as $file ) {
					unlink( $file[1] );
				}
			}
		}
		return null;
	}

	//	If the user has supplied a banner or avatar image, they will be served.
	//	If not, they will be autogenerated.
	function generate_user_images( $banner, $avatar ): array {
		global $server;

		//	Generate the banner link.
		if ( !is_null( $banner ) && file_exists( $banner ) ) {
			$banner_URl  = "https://{$server}/{$avatar}";
			$banner_mime = mime_content_type( $avatar );
		} else {
			$banner_URl  = "https://{$server}/banner";
			$banner_mime = "image/webp";
		}

		//	Generate the avatar link.
		if ( !is_null( $avatar ) && file_exists( $avatar ) ) {
			$avatar_URl  = "https://{$server}/{$avatar}";
			$avatar_mime = mime_content_type( $avatar );
		} else {
			$avatar_URl  = "https://{$server}/avatar";
			$avatar_mime = "image/webp";
		}

		return [ $banner_URl, $banner_mime, $avatar_URl, $avatar_mime ];
	}

	//	Output a placeholder image.
	function image( string $type ): void {
		switch ( $type ) {
			case "banner":
				header("Content-type: image/webp" );
				echo base64_decode( "UklGRkIAAABXRUJQVlA4TDUAAAAv28V8AAfQo5b2qP8BAEX6/58i+p/63//+97///e9///vf//73v//973//+9///ve///1PNAA=" );
				break;

			case "avatar":
				header("Content-type: image/webp" );
				echo base64_decode( "UklGRiQAAABXRUJQVlA4TBcAAAAvJ8AJAAdQ4P7Xov8BICH8P69G9D81AAA=" );
				break;

			default:
				http_response_code( 404 );
				break;
		}
		die();
	}
//	"One to stun, two to kill, three to make sure"
die();
die();
die();