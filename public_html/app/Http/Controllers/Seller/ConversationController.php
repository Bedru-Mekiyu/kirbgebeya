<?php

namespace App\Http\Controllers\Seller;

use Illuminate\Http\Request;
use App\Models\Conversation;
use App\Models\BusinessSetting;
use App\Models\Message;
use App\Models\ProductQuery;
use Auth;

class ConversationController extends Controller
{
    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index()
    {
        if (BusinessSetting::where('type', 'conversation_system')->first()->value == 1) {
            $conversations = Conversation::where('sender_id', Auth::user()->id)->orWhere('receiver_id', Auth::user()->id)->orderBy('updated_at', 'desc')->paginate(5);
            return view('seller.conversations.index', compact('conversations'));
        } else {
            flash(translate('Conversation is disabled at this moment'))->warning();
            return back();
        }
    }

    /**
     * Display the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function show($id)
    {
        $conversation = Conversation::findOrFail(decrypt($id));
        if ((int) $conversation->sender_id !== (int) Auth::id() && (int) $conversation->receiver_id !== (int) Auth::id()) {
            abort(403, 'Unauthorized action.');
        }
        if ($conversation->sender_id == Auth::user()->id) {
            $conversation->sender_viewed = 1;
        } elseif ($conversation->receiver_id == Auth::user()->id) {
            $conversation->receiver_viewed = 1;
        }
        $conversation->save();
        return view('seller.conversations.show', compact('conversation'));
    }

    /**
     * Display the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function refresh(Request $request)
    {
        $conversation = Conversation::findOrFail(decrypt($request->id));
        if ((int) $conversation->sender_id !== (int) Auth::id() && (int) $conversation->receiver_id !== (int) Auth::id()) {
            abort(403, 'Unauthorized action.');
        }
        if ($conversation->sender_id == Auth::user()->id) {
            $conversation->sender_viewed = 1;
            $conversation->save();
        } else {
            $conversation->receiver_viewed = 1;
            $conversation->save();
        }
        return view('frontend.'.get_setting('homepage_select').'.partials.messages', compact('conversation'));
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function message_store(Request $request)
    {
        $authUser = Auth::user();
        $conversation = Conversation::findOrFail($request->conversation_id);
        if ((int) $conversation->sender_id !== (int) $authUser->id && (int) $conversation->receiver_id !== (int) $authUser->id) {
            abort(403, 'Unauthorized action.');
        }

        $request->validate(['message' => 'required|string|max:5000']);

        $message = new Message;
        $message->conversation_id = $conversation->id;
        $message->user_id = $authUser->id;
        $message->message = $request->message;
        $message->save();

        $conversation = $message->conversation;
        $conversation->sender_viewed = "0";
        $conversation->receiver_viewed = "1";
        $conversation->save();

        return back();
    }
    
}
