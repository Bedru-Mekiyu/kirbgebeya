<?php

namespace App\Http\Controllers\Api\V2\Seller;

use App\Http\Resources\V2\MessageCollection;
use App\Http\Resources\V2\Seller\ConversationCollection;
use App\Http\Resources\V2\Seller\ConversationResource;
use Illuminate\Http\Request;
use App\Models\Conversation;
use App\Models\BusinessSetting;
use App\Models\Message;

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
            $conversations = Conversation::where('receiver_id', auth()->user()->id)
                ->orderBy('created_at', 'desc')
                ->get();
            return  ConversationResource::collection($conversations);
        } else {
            return $this->failed(translate('Conversation is disabled at this moment'));
        }
    }


    public function send_message_to_customer(Request $requrest)
    {
        $conversation = Conversation::where('id', $requrest->conversation_id)
            ->where('receiver_id', auth()->user()->id)
            ->first();

        if($conversation){
            $requrest->validate(['message' => 'required|string|max:5000']);
            $message = new Message();
            $message->conversation_id = $conversation->id;
            $message->user_id = auth()->user()->id;
            $message->message = $requrest->message;
            $message->save();

            return $this->success(translate('Message send successfully'));
        }

        return response()->json([
            'result' => false,
            'message' => translate('You cannot send this message.'),
        ], 403);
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
        if ((int) $conversation->sender_id !== (int) auth()->id() && (int) $conversation->receiver_id !== (int) auth()->id()) {
            return response()->json([
                'result' => false,
                'message' => translate('Unauthorized'),
            ], 403);
        }
        if ($conversation->sender_id == auth()->user()->id) {
            $conversation->sender_viewed = 1;
        } elseif ($conversation->receiver_id == auth()->user()->id) {
            $conversation->receiver_viewed = 1;
        }
        $conversation->save();

        return new ConversationCollection($conversation);
    }

    public function showMessages($id)
    {
        $conversation = Conversation::findOrFail($id);
        if ($conversation->receiver_id == auth()->user()->id) {
            $messages = Message::where("conversation_id",$id)->orderBy('created_at', 'DESC')->get();
            return new MessageCollection($messages);
        } else {
            return $this->failed(translate('You cannot see this message.'));
        }
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function destroy($id)
    {
        $conversation = Conversation::findOrFail(decrypt($id));
        if ((int) $conversation->sender_id !== (int) auth()->id() && (int) $conversation->receiver_id !== (int) auth()->id()) {
            return response()->json([
                'result' => false,
                'message' => translate('Unauthorized'),
            ], 403);
        }
        foreach ($conversation->messages as $key => $message) {
            $message->delete();
        }
        if (Conversation::destroy($conversation->id)) {
            flash(translate('Conversation has been deleted successfully'))->success();
            return back();
        }
    }
}
