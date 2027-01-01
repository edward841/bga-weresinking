<?php
/**
 * ------
 * BGA framework: Gregory Isabelli & Emmanuel Colin & BoardGameArena
 * weresinking implementation : © Edward Niemann <edward.niemann841@gmail.com>
 * 
 * This code has been produced on the BGA studio platform for use on http://boardgamearena.com.
 * See http://en.boardgamearena.com/#!doc/Studio for more information.
 * -----
 *
 * Game.php
 *
 * This is the main file for your game logic.
 *
 * In this PHP file, you are going to defines the rules of the game.
 */
declare(strict_types=1);
namespace Bga\Games\weresinking;
use Bga\GameFramework\Actions\Types\IntArrayParam;
use Bga\GameFramework\Actions\CheckAction;
use Bga\GameFramework\UserException;
require_once(APP_GAMEMODULE_PATH . "module/table/table.game.php");

class Game extends \Table
{
    /**
     * Your global variables labels:
     *
     * Here, you can assign labels to global variables you are using for this game. You can use any number of global
     * variables with IDs between 10 and 99. If your game has options (variants), you also have to associate here a
     * label to the corresponding ID in `gameoptions.inc.php`.
     *
     * NOTE: afterward, you can get/set the global variables with `getGameStateValue`, `setGameStateInitialValue` or
     * `setGameStateValue` functions.
     */
    public function __construct()
    {
        parent::__construct();

        $this->initGameStateLabels([
            "my_first_global_variable" => 10,
            "my_second_global_variable" => 11,
            "my_first_game_variant" => 100,
            "my_second_game_variant" => 101,
        ]);        

        // Initialize the three decks: Water, Breaches, and Cannons
        $this->water = $this->getNew('module.common.deck');
        $this->water->init('water');

        $this->breaches = $this->getNew('module.common.deck');
        $this->breaches->init('breach');
        
        $this->cannons = $this->getNew('module.common.deck');
        $this->cannons->init('cannon');
    }

    public function stCheckForBreaches()
    {
        // There is a water card for each permanent breach 
        $water = (int) $this->globals->get('PERMANENT_BREACHES');

        // For each breach card in the breaches column, add a water card for each water symbol (denoted by 'scale' in the material file)
        foreach ($this->breaches->getCardsInLocation('breachesColumn') as $cardId => $details)
            $water += $this->tokens['breaches'][$details['type']]['scale'];

        // Notify client to deal water cards to the Water Column
        $this->notify->all('checkForBreachesMessage', clienttranslate('Step 1). Check For Breaches'));
        $this->notify->all('checkForBreaches', clienttranslate('${waterNbr} card(s) to the Water Column'), array(
            'waterNbr' => $water, // Needed for the notification's message
            'cards' => array_map(fn($id): array => ['id' => $id, 'type' => 'backside', 'type_arg' => 0], $this->pickCardsForWaterColumn($water)),
        ));
        $this->gamestate->nextState();
    }

    public function stCheckWaterThreshold()
    {
        $waterCardNbr = $this->water->countCardInLocation('waterColumn');   

        // Check the water threshold. If equal to or greater, then carry out sinking procedures.
        $numPlayers = $this->getPlayersNumber();
        $thresholdLevel = $this->globals->get('THRESHOLD_LEVEL');
        $waterThreshold = (int) $this->tokens['thresholdSheets']["$numPlayers players"]["level $thresholdLevel"]['threshold'];

        $this->notify->all('checkWaterThresholdMessage', clienttranslate('Step 2). Check Water Threshold:'));
        $this->notify->all('checkWaterThreshold', clienttranslate('Cards in Water Column: ${waterCardNbr}, Water Threshold: ${waterThreshold}'), array(
            'waterCardNbr' => $waterCardNbr,
            'waterThreshold' => $waterThreshold,    
        ));
        if ($waterCardNbr >= $waterThreshold)
        {
            // Sinking procedures here
            // STEP 1: Remove the lowest section of the ship from the game and take out its two Chest Tokens (without revealing them)
            // STEP 2: Place the Chest Tokens face-down in the bottom of the Breaches Column
            $thresholdLevel *= -1;
            $chestIds = array_keys($this->getCollectionFromDB("SELECT `chest_id` FROM `chests` WHERE `location`='$thresholdLevel'"));
            $this->DbQuery("UPDATE `chests` SET `location`='0' WHERE `location`='$thresholdLevel'");
            $thresholdLevel *= -1;

            $this->notify->all('sinkingProcedures', clienttranslate('The number of cards is equal to or greater than the Water Threshold. Continue on to sinking procedures.'), array(
                'playerNbr' => $this->getPlayersNumber(),
                'thresholdLevel' => $this->globals->get('THRESHOLD_LEVEL'),
                'deckNbr' => $this->water->countCardInLocation('deck') + $this->water->countCardInLocation('discard') + $this->water->countCardInLocation('waterColumn') + $this->water->countCardInLocation('treasureColumn'),
                'chests' => $chestIds,
            ));

            // STEP 3: Move the Threshold Sheet to the next level
            $thresholdLevel = $this->globals->inc('THRESHOLD_LEVEL', 1);

            // STEP 4: Shuffle all cards in the Water deck, disard pile, and water and treasure columns to create a new water deck
            // (but first we make sure all those cards are facedown to prevent future issues)
            foreach (['discard', 'waterColumn', 'treasureColumn'] as $location)
            {
                $cardIds = array_keys($this->water->getCardsInLocation($location));
                if (count($cardIds) == 0)
                    continue;
                $this->setCardsOrientation($cardIds, false);
                $this->water->moveAllCardsInLocation($location, 'deck');
            }
            $this->water->shuffle('deck');

            // STEP 5: If there are any Breach cards in the Breaches column, discard all Breach cards and gain 1 Permanent Breach Token. Add the Permanent Breach Token to the top of the Breaches columm.
            if ($this->breaches->countCardInLocation('breachesColumn') > 0)
            {
                foreach ($this->breaches->getCardsInLocation('breachesColumn') as $card)
                    $this->breaches->insertCardOnExtremePosition($card['id'], 'deck', false);
                $this->globals->inc('PERMANENT_BREACHES', 1);
            }

            // STEP 6: Flip over the First Mate scroll and continue the round on Step 3 of the Duties Checklist.
        }
        else 
            $this->notify->all('checkWaterThreshold', clienttranslate('The number of cards is less than the Water Threshold. Continue on to the Threat Phase'));

        ($thresholdLevel <= 4) ? $this->gamestate->nextState('next') : $this->gamestate->nextState('endGame');
    }   
    
    public function stDealWaterAndTreasure()
    {
        $this->notify->all('dealWaterAndTreasureMessage', clienttranslate('Step 3.) Deal Water and Treasure'));
        
        // Making a list of all the cards added for the client to do proper animations
        $cards = [];
        $thresholdLevel = (int) $this->globals->get('THRESHOLD_LEVEL');
        $thresholdPanelInfo = $this->tokens['thresholdSheets']["{$this->getPlayersNumber()} players"]["level $thresholdLevel"];
        
        // Pick the correct number of cards for the water column according to the threshold sheet
        $waterIds = $this->pickCardsForWaterColumn((int) $thresholdPanelInfo['water']);
        foreach ($waterIds as $id)
            $cards[] = ['id' => $id, 'type' => 'backside', 'type_arg' => 0];

        // Draw the correct number of cards for the treasure column. If you find a clear water, put it in the water column and keep drawing.
        // (since the default value of card_face_up is true, the waters we find will have the proper card_face_up value by default)
        $remainingTreasures = (int) $thresholdPanelInfo['treasure'];
        $clearWaterNbr = 0;
        $faceupCardIds = [];
        while ($remainingTreasures > 0)
        {
            // Whether its a clear water or a treasure, this will work either way.
            $card = $this->water->getCardOnTop('deck');
            $cards[] = ['id' => (int) $card['id'], 'type' => $card['type'], 'type_arg' => $card['type_arg']];
            $faceupCardIds[] = $card['id'];

            if ($card['type'] === 'clearWater')
            {
                $this->addToColumn('waterColumn');
                $clearWaterNbr++;
            }
            else
            {
                $this->addToColumn('treasureColumn');
                $remainingTreasures--;
            }
        }
        $this->setCardsOrientation($faceupCardIds, true);
        $this->notify->all('dealWaterAndTreasure', clienttranslate('Dealt ${waterNbr} cards to Water Column. Dealt ${treasureNbr} Treasures. Dealt ${clearWaterNbr} additional Clear Waters.'), array(
            'waterNbr' => $thresholdPanelInfo['water'],
            'treasureNbr' => $thresholdPanelInfo['treasure'],
            'clearWaterNbr' => $clearWaterNbr,
            'cards' => $cards,
        )); 
        $this->gamestate->nextState();
    }

    public function stRollEnemyDice()
    {
        $this->notify->all('rollEnemyDiceMessage', clienttranslate('Step 4). Roll and Resolve Enemy Dice'));

        // Get the ids of all the attack die (both basic and special attack dice)
        // Generate the correct number of random values 
        // $$\forall x \in $rolls, x \in {1,2,3,4,5,6} $$
        $diceIds = $this->getCollectionFromDB("SELECT `die_id`, `type` FROM `dice` WHERE `type` IN ('basic', 'special')");
        $rolls = array();
        for ($x = 0; $x < count($diceIds); $x++)
        {
            $rolls[] = \bga_rand(1,6);  
        }

        // Update the dice values in the database with the new values
        $diceRollMapping = array();
        $updateString = '';
        foreach (array_keys($diceIds) as $id)
        {
            $roll = array_pop($rolls);
            $diceRollMapping[$id] = $roll;
            $updateString .= "WHEN $id THEN $roll ";
        }
        $spliced = implode(',', array_keys($diceIds));
        $this->DbQuery("UPDATE `dice` SET `value` = CASE `die_id` $updateString END WHERE `die_id` in ($spliced)");

        // So far we have only worked with the DB die values (1-6)
        // We now need to interpret those values in the context of the die types so that it means something in the notification
        $enemy = $this->globals->get('ENEMY');
        $attacks = array();
        foreach (array_keys($diceIds) as $id)
        {
            $dieType = $diceIds[$id]['type'];
            $attack = $this->tokens['diceMappings'][$dieType][$diceRollMapping[$id]];
            if ($attack == null)
                $attack = 'Blank';
            
            // Stats work
            $attackLowercase = strtolower($attack);
            $this->bga->tableStats->inc("{$dieType}_rolls", 1); 
            $this->bga->tableStats->inc("{$dieType}_{$attackLowercase}_rolls", 1);  

            if (strlen($attack) == 1)
                $attack = $this->tokens['enemySheets'][$enemy]["specialAttack$attack"]['name']; 
            $attacks[] = clienttranslate($attack);
        }
        $this->notify->all('rollEnemyDice', clienttranslate('Rolled ${rollResult}'), array(
            'rollResult' => implode(', ', $attacks),
            'diceRollMapping' => $diceRollMapping,
        ));
        $this->gamestate->nextState();
    }

    public function stResolveEnemyDice()
    {
        // Get the dice data from database
        $diceIds = $this->getCollectionFromDB("SELECT `die_id`, `type`, `value` FROM `dice` WHERE `type` IN ('basic', 'special')");

        // Convert this complex array to a simple array of just the values we need (one of 1, 2, Water, Breach, Cannon, null to indicate die results)
        $dice = array();
        foreach ($diceIds as $id => $details)
        {
            $dice[$id] = $this->tokens['diceMappings'][$details['type']][$details['value']];
        }

        // Sort the results by the order given in material.inc.php (special attack 1, special attack 2, Water, Breach, Cannon, blank)
        // (rulebook specifies results should be resolved in order of special attack 1, special attack 2, and then everything else in no particular order)
        // Default sorting algorithm should be fine for such a small list (6 values at longest)
        uasort($dice, function($a, $b) {
            return $this->tokens['diceOrder'][$a] <=> $this->tokens['diceOrder'][$b];
        });
        $this->debug('Dice roll: {' . implode(',', array_values($dice)) . '}');

        // This game's enemy
        $enemy = $this->globals->get('ENEMY');

        // Resolve each result
        foreach ($dice as $id => $result)
        {
            // Functional programming method for redirecting to the correct function to resolve the die roll
            // null indicates blank roll, basic attack types are denoted plainly ('water', 'breach', or 'cannon'), and special attack are indicated by either '1' or '2'
            // The three basic types (Water, Breach, Cannon) get redirected to their resolveBasic{attack} functions
            // The two special attacks get directed to the proper enemy's attack (e.g. resolveKrakenAttack1)
            $attack = '';
            if ($result === null)
                // We can break because all the null (blank dice) are sorted to the end of the results list
                break; 
            else if (strlen($result) > 1)
                $attack = "resolveBasic{$result}";
            else
                $attack = "resolve{$enemy}Attack{$result}";

            $this->$attack();
        }

        $this->gamestate->nextState();
    }

    public function stDeclareDialHelper()
    {
        $playerInfo = $this->getCollectionFromDB('SELECT `player_id`, `custom_order`, `dial_location` FROM `player` ORDER BY `custom_order`');
        
        // If anyone still needs to declare their dial, give the next person a turn
        // Else go to the next state
        $readyForNextStep = true;
        foreach ($playerInfo as $playerId => $details)
        {
            if ($details['dial_location'] === 'player')
            {
                $this->giveExtraTime($playerId);
                $this->gamestate->changeActivePlayer($playerId);
                $readyForNextStep = false;
                break;
            }   
        }

        if ($readyForNextStep)
            $this->gamestate->nextState('revealDial');
        else
            $this->gamestate->nextState('declareDial');
    }

    public function stRevealDial()
    {
        // Location: where the dial was placed initially
        // Value: the dial's proper home for that round

        // Correct the turn order to align with the current turn order and dial locations
        // Determine proper order
        $playerInfo = $this->getCollectionFromDB('SELECT `player_id`, `dial_location`, `dial_value` FROM `player` ORDER BY `custom_order`');
        $sorted = ['bucket' => [], 'plunder' => [], 'patch' => [], 'fire' =>[]];    
        $sortedLiars = ['bucket' => [], 'plunder' => [], 'patch' => [], 'fire' =>[]];   
        foreach ($playerInfo as $playerId => $details)
        {
            if ($details['dial_value'] === $details['dial_location'])
                $sorted[$details['dial_value']][] = $playerId;
            else
                $sortedLiars[$details['dial_location']][] = $playerId;
        }
        $sortedLiars = array_merge($sortedLiars['bucket'], $sortedLiars['plunder'], $sortedLiars['patch'], $sortedLiars['fire']);
        foreach ($sortedLiars as $playerId)
            $sorted[$playerInfo[$playerId]['dial_value']][] = $playerId;
        $sorted = array_merge($sorted['bucket'], $sorted['plunder'], $sorted['patch'], $sorted['fire']);

        // Update the database to reflect new order
        $updateString = '';
        foreach ($sorted as $order => $playerId)
            $updateString .= "WHEN $playerId THEN " . $order+1 . ' ';
        $this->DbQuery("UPDATE `player` SET `custom_order` = CASE `player_id` $updateString END");
        $this->globals->set('PREVIOUS_PLAYER', 'none');
    
        // Notify the front end
        $this->notify->all('revealDials', '', array(
            'new_turn_order' => $sorted,
            'dials' => $playerInfo,
            'screech' => $this->globals->get('SIRENS_SCREECH'),
        ));
        
        // Stats work
        // Since fire is the only action that can end the game, it is the only one that needs treated differently for counting turns
        foreach ($playerInfo as $id => $details)
        {
            if ($details['dial_value'] !== 'fire')
                $this->bga->playerStats->inc("{$details['dial_value']}_turns", 1, $id);
        }

        $this->gamestate->nextState('next');
    }

    // This will be the new game state that will act as the brain of the operation. It shall manage round structure, turn order, updates to the database to reflect or prepare for game state changes
    public function stBrain()
    {
        $nextPlayer = $this->getNextPlayer();
        $nextAction = 'nextRound';

        if ($nextPlayer > 0)
        {
            $this->giveExtraTime($nextPlayer);
            $nextAction = $this->getUniqueValueFromDB("SELECT `dial_value` FROM `player` WHERE `player_id`='$nextPlayer'");

            // Reset the LIST if we are done with patching and doing something else
            if ($nextAction !== 'patch' && array_key_exists('availableHammers', (array) $this->globals->get('LIST')))
                $this->globals->set('LIST', array());

            switch ($nextAction)
            {
                case 'bucket':
                    // Bucketing is straightforward, we just need to 
                    //  1. Change active player
                    //  2. Indicate they need to draw first (FLAG=true) 
                    //  3. Indicate whether they are drawing 1 or 2 cards (COUNTER=1 or COUNTER=2)

                    // 1. Update active player
                    $this->gamestate->changeActivePlayer($nextPlayer);
                    $this->globals->set('PREVIOUS_PLAYER', $nextPlayer);

                    // 2. Set FLAG to true (indicates that the player needs to draw now)
                    $this->globals->set('FLAG', true);

                    // 3. Set COUNTER to indicate how many draws are needed
                    // If there is another player to go and their action is bucketing then only draw 1, else draw 2
                    // (and remember $nextPlayer needs updated since we changed active player)
                    $nextPlayer = $this->getNextPlayer();
                    $scale = ($nextPlayer > 0 && $this->getUniqueValueFromDB("SELECT `dial_value` FROM `player` WHERE `player_id`='$nextPlayer'") === 'bucket') ? 1 : 2;
                    $this->globals->set('COUNTER', $scale);
                    break;

                case 'plunder':
                    // Plundering is a lot more complicated. There are multiple possible outcomes. We need to decide which one we have and handle it appropriately.
                    //  1. There is only one plunderer. Give them everything and move on
                    //  2. There are several plunderers but theres is enough to go around
                    //  3. There are more plunderers than treasure! All the treasure is lost and move on 
                    $playerInfo = $this->getCollectionFromDB('SELECT `player_id`, `custom_order`, `dial_value` FROM `player` ORDER BY `custom_order`');
                    $dialValues = array_column(array_values($playerInfo), 'dial_value'); 
                    $plunderingPlayersNbr = array_count_values($dialValues)['plunder'];
                    $treasureNbr = $this->water->countCardInLocation('treasureColumn');
                    $moveOnToNextAction = false;

                    // 1. Only 1 plunderer! Give them all that precious treasure ARGH!! 
                    //    (no need for player states, give them the treasure and restart the brain state
                    if ($plunderingPlayersNbr == 1)
                    {
                        // We need the cards in question (in card format for the notifications)
                        $cardsDrawn = $this->water->getCardsInLocation('treasureColumn');

                        // Move the cards to the player's hand
                        $this->water->moveAllCardsInLocation('treasureColumn', 'hand', null, $nextPlayer);

                        // Notify the frontend of the cards drawn
                        $this->notifyForCardsDrawn($nextPlayer, $cardsDrawn);
                    
                        // Update the database so that those cards are facedown (minor but keeps the obfuscation right)
                        // Must occur AFTER the notification: 
                        //  Since they were faceup, these cards were not obfuscated from other players in the notification
                        $this->setCardsOrientation(array_column($cardsDrawn, 'id'), false);
                            
                        // Indicating the plundering is done and we can do a different action
                        $moveOnToNextAction = true;

                        // Stats work
                        $this->bga->tableStats->inc('treasure_plundered', count($cardsDrawn));
                    }
                    // 2. Several plunderers with enough to go around
                    else if ($treasureNbr >= $plunderingPlayersNbr || !$this->globals->get('FLAG'))
                    {
                        // Setting FLAG to false indicates treasure is getting divided (Makes future brain visits for plundering much simpler)
                        $this->globals->set('FLAG', false); 
                        $this->globals->set('PREVIOUS_PLAYER', $nextPlayer);
                        $this->globals->set('COUNTER', 1);
                        $this->gamestate->changeActivePlayer($nextPlayer);
                    }
                    // 3. Too many plunderers, not enough treasure! 
                    //    (no need for player states, just move on to the next helper state
                    else 
                    {
                        $cards = $this->water->getCardsInLocation('treasureColumn');
                        $this->notify->all('resolvePlunderMessage', clienttranslate('Since there are more plunderers than treasures, all the treasure is discarded.'), array());
                        $this->setCardsOrientation(array_column($cards, 'id'), false);
                        $this->notifyForCardsDiscarded(array_values($cards), -1, 'discard', false);
                        foreach ($cards as $card)
                            $this->discard(intval($card['id']));
                        $moveOnToNextAction = true;
                    }

                    // This action was resolved entirely in the game state (either 1 player or too many players plundered)
                    if ($moveOnToNextAction)
                    {
                        $lastPlunderer = array_keys($playerInfo)[count($dialValues) - 1 - array_search('plunder', array_reverse($dialValues))];
                        $this->globals->set('PREVIOUS_PLAYER', $lastPlunderer);

                        // Resolve Tempting Tune if active, else move on to the next state
                        if ($this->globals->get('SIRENS_TEMPTING_TUNE') > 0)
                        {
                            $this->globals->set('FLAG', false); 
                            $this->gamestate->changeActivePlayer($lastPlunderer);
                        }
                        else
                            $nextAction = 'again';
                            // No need to update FLAG since it should still be true
                    }
                    // Else we need the plunder active state to get player input and conveniently the value of $nextAction is still 'plunder'
                    break;

                case 'patch':
                    // Dont update active player because its a multiactiveplayer state 
                    $this->globals->set('PREVIOUS_PLAYER', $nextPlayer); 

                    // Set FLAG to true (indicates that the player needs to draw now)
                    $this->globals->set('FLAG', true);

                    // If this is the first patching player, set up the LIST to contain a list of all hammers
                    // failedBreaches should reset at the beginning of each patching player's turn 
                    //      (maybe someone said no during someone elses turn because they want to do it on their turn?)
                    $list = (array) $this->globals->get('LIST');
                    $list['failedBreaches'] = array();
                    if (!array_key_exists('availableHammers', $list))
                    {
                        $patchingPlayers = $this->getObjectListFromDB("SELECT `player_id` FROM `player` WHERE `dial_value` = 'patch' ORDER BY `custom_order`", true);
                        $list['availableHammers'] = array_values($patchingPlayers);
                    }
                    $this->globals->set('LIST', $list);
                    $this->gamestate->setPlayersMultiactive(array($nextPlayer), 'resolvePatch', true);
                    break;
                    
                case 'fire':
                    // Update active player
                    $this->gamestate->changeActivePlayer($nextPlayer);
                    $this->globals->set('PREVIOUS_PLAYER', $nextPlayer); 

                    // Set FLAG to true (indicates that the player needs to draw now)
                    $this->globals->set('FLAG', true);
                    $this->globals->set('COUNTER', 0);
                    break;

                default:
                    // Log some error here
                    break;
            }
        }       
        // upkeep
        else 
        {
            // Update round counter
            $this->bga->tableStats->inc("rounds_number", 1);

            // Check hand size
            $this->checkHandSize();

            // Pass First Mate to the left
            $playerInfo = $this->getCollectionFromDB("SELECT `player_id`, `player_no` FROM player ORDER BY `player_no`", true);
            $oldFirstMate = $this->globals->get('FIRST_MATE');
            $newFirstMateIndex = $playerInfo[$oldFirstMate] % count($playerInfo); // Going from 1 indexed to 0 indexed, so we don't need the + 1 you'd expect here
            $newFirstMate = array_keys($playerInfo)[$newFirstMateIndex];
            $this->globals->set('FIRST_MATE', $newFirstMate);

            // Update the custom_order field to reflect the new First mate
            $updateString = '';
            $newFirstMateIndex++; // Adjust for player_no and custom_order being 1 indexed instead of 0 indexed
            for ($i = 1; $i <= count($playerInfo); $i++)
                $updateString .= "WHEN $i THEN " . ($i - $newFirstMateIndex + 60) % count($playerInfo) + 1 . ' '; 

            //  The + 60 is to avoid the negative domain of %, LCM({3,4,5,6}) = 60. Really it could have been any multiple of current player count
            $this->DbQuery("UPDATE `player` SET `custom_order` = CASE `player_no` $updateString END");

            // Reset globals for a new round
            $this->DbQuery("UPDATE `player` SET `dial_location` = 'player'");
            $this->globals->set('PREVIOUS_PLAYER', 'none');
            $this->globals->set('FLAG', true);
            $this->globals->set('COUNTER', 0);
            $this->globals->set('LIST', []);

            // Resetting enemy effects
            $this->globals->set('KRAKEN_ANGERED', 0);
            $this->globals->set('SHARK_CHOMP_CHOMP', 0);
            $this->globals->set('SHARK_SUBMERGED', 0);
            $this->globals->set('SIRENS_TEMPTING_TUNE', 0);
            $this->globals->set('SIRENS_SCREECH', false);

            $this->notify->all('roundUpkeep', '', array(
                'firstMate' => $newFirstMate,
            ));
        }


        // Commence state change, all prepwork completed
        // Will direct to whichever active state handles the nextAction if there is another action to be done
        // If there is not another action to be done, goes to STATE_UPKEEP
        $this->gamestate->nextState($nextAction);
    }
                    
    public function stPlayCardHelper()
    {
        $this->gamestate->nextState("next");
    }

    public function checkHandSize()
    {
        $playerCardNbr = $this->water->countCardsByLocationArgs('hand');
        foreach ($playerCardNbr as $playerId => $nbr)
        {
            // If you are below 2 cards, you must draw cards from the Water Deck until you have 2 cards
            if ($nbr < 2)
                $this->notifyForCardsDrawn($playerId, $this->water->pickCards(2 - $nbr, 'deck', $playerId));

            // If you have over 10 cards, you must randomly discard cards until you have 10 cards
            else if ($nbr > 10)
            {
                $discards = [];
                while ($nbr-- > 10)
                    $discards[] = $this->discard($this->getRandomCardFrom($playerId));
                $this->notifyForCardsDiscarded($discards, $playerId);
            }
        }

    }

//  public function stEndGameScoring()
//  {
//      //var_dump('END GAME SCORING HERE');
//      $enemyDefeated = $this->globals->get('ENEMY_HP') <= 0;
//      $shipSinks = $this->globals->get('THRESHOLD_LEVEL') > 4;
//      if (!$enemyDefeated && !$shipSinks)
//          throw new \BgaSystemException('stEndGameScoring: Enemy not defeated and ship not sunk! Should not be here!');
//      
//      $endScores = $this->getEndScores();
//
//      // If $enemyDefeated then greatest pointCount wins and least handCount is tiebreaker
//      // If $shipSinks then least handCount wins and greatest pointCount is tiebreaker
//      foreach ($endScores as $id => $details)
//      {
//          $this->bga->playerScore->set($id, $enemyDefeated ? $details['pointCount'] : $details['handCount']);
//          $this->bga->playerScoreAux->set($id, $enemyDefeated ? $details['handCount'] : $details['pointCount']);
//      }
//      $this->notify->all('endScores', '', ['endScores' => $endScores]);
//
//      // Straight from the docs for how to handle reverse scoring or reverse aux scoring (https://en.doc.boardgamearena.com/Main_game_logic:_Game.php#Tie_breaker)
//      $playersDb = $this->getCollectionFromDB("SELECT * FROM `player`");
//      $players = Player::fromPlayersDb($playersDb);
//      $this->gamestate->nextState('gameEnd');
//      return $enemyDefeated ? GameResult::individualRanking($players, reverseScoreAux: true) : GameResult::individualRanking($players, reverseScore: true);
//  }
    
    public function actDeclareDial(string $value, string $location)
    {
        $this->debug("actDeclareDial: value: $value, location $location");

        $this->checkAction('actDeclareDial');
        $currentActions = $this->argDeclareDial()['possibleActions'];
        if (!in_array($value, $currentActions, true) || !in_array($location, $currentActions, true))
            throw new \BgaSystemException("actDeclareDial: value: '$value', location: '$location' not allowed");

        $activePlayer = $this->getActivePlayerId();
        $this->DbQuery("UPDATE `player` SET `dial_value`='$value', `dial_location`='$location' WHERE `player_id`=$activePlayer");
        $screech = $this->globals->get('SIRENS_SCREECH');

        if ($screech)
        {
            $this->notify->all('actDeclareDial', clienttranslate('${player_name} declared their dial'),
                array(
                    'player_id' => $activePlayer,
                    'player_name' => $this->getPlayerNameById((int) $activePlayer),
                    'screech' => $screech,
                ));
        }
        else
        {
            $this->notify->all('actDeclareDial', clienttranslate('${player_name} placed their dial in the ${dial_location}'),
                array(
                    'player_id' => $activePlayer,
                    'player_name' => $this->getPlayerNameById((int) $activePlayer),
                    'dial_location_shorthand' => $location,
                    'dial_location' => $this->tokens['actionToColumn'][$location],
                    'screech' => $screech,
                ));
        }

        $this->gamestate->nextState('next');
    }

    public function actDraw(string $cardId, string $location)
    {
        // Check that the paramaters are allowed by redirecting to the correct arg function with functional programming technique
        // It might seem odd to have different arg functions, but this simple draw is an allowed action in all four dial actions (even fire if playing skullsairs)
        // and they all work the same at their core but have access to different cards and have little details to control flow
        $playerId = $this->gamestate->getActivePlayerList()[0];
        $currentState = $this->getStateName();
        $argFunction = 'arg' . ucfirst($currentState);
        $args = $this->$argFunction();

        if ($location === 'deck')
            $cardId = $args['possibleIdsDraw'][0];

        // Fail the draw iff: Draw is not in the arg's possibleActions, the given location is wrong, or the given cardId is wrong
        // It might seem silly to check if actDraw is in possibleActions array since we already verified it is allowed by the state. 
        // This lets us to control at what point the player can do each subaction (managing the order of operations for multistep actions like bucket)
        $message = '';
        if (!in_array('Draw', $args['possibleActions'], true)) 
        {
            $possibleActions = implode(',', $args['possibleActions']);
            $message = "Draw not in possibleActions: <$possibleActions>";
        }
        else if ($location !== $args['location'])
            $message = "Location given: $location, expected <{$args['location']}>";

        // $args['possibleIdsDraw'] is a list of ids of cards that could be drawn, where $args['possibleToDraw'] is a list of the cards that could be drawn
        // 'possibleIdsDraw' was the original idea, I think Im going to refactor to 'possibleToDraw' to work better with selecting cards in the frontend
        // We will probably phase out 'possibleIdsDraw' and move to the 'possibleToDraw' model but in the transitional time we'll just allow both 
        else if (in_array('possibleIdsDraw', array_keys($args)) && !in_array((int) $cardId, $args['possibleIdsDraw'], true))
        {
            $possibleIds = implode(',', $args['possibleIdsDraw']);
            $message = "CardId given: $cardId, expected to be one of <$possibleIds>";
        }
        else if (in_array('possibleToDraw', array_keys($args)) && !in_array($cardId, array_column($args['possibleToDraw'], 'id')))
        {
            $possibleIds = implode(',', array_column($args['possibleToDraw'], 'id'));
            $message = "CardId given: $cardId, expected to be one of <$possibleIds>";
        }
        else if (count(array_intersect(array_keys($args), ['possibleIdsDraw', 'possibleToDraw'])) == 0)
            $message = 'No possibleIdsDraw or possibleToDraw found in args, one needed to verify cardId';
        
        if ($message !== '')
            throw new \BgaSystemException("actDraw: cardId: '$cardId', location: '$location' not allowed in state {$this->getStateName()}\n($message)");

        // Proceed now that all input has been verified: Move the indicated card to the active player's hand, notify frontend, and mark the card as facedown
        $card = $this->water->getCard($cardId);
        $this->notifyForCardsDrawn(intval($playerId), array($card));
        $this->setCardOrientation(intval($cardId), false);

        // Deck has to be a separate case because $cardId is a dummy value if the location is the deck!
        if ($location === 'deck')
            $this->water->pickCard('deck', $playerId);
        else
            $this->water->moveCard($cardId, 'hand', $playerId);

        // Stats work
        if ($location === 'waterColumn')
            $this->bga->tableStats->inc('water_bucketed', 1);
        else if ($location === 'treasureColumn')
            $this->bga->tableStats->inc('treasure_plundered', 1);
        $this->bga->playerStats->inc('cards_drawn', 1, (int) $playerId);

        // If COUNTER decremented is 0, then move on to whatever comes next
        $again = false;
        if ($this->globals->inc('COUNTER', -1) <= 0)
        {
            if ($currentState === 'resolveBucket')
            {
                // Determine how many cards need to be discarded (lastPersonToBucket ? 2 : 1)
                $nextPlayer = $this->getNextPlayer();
                $scale = ($nextPlayer > 0 && $this->getUniqueValueFromDB("SELECT `dial_value` FROM `player` WHERE `player_id`='$nextPlayer'") === 'bucket') ? 1 : 2;
                $this->globals->set('COUNTER', $scale);

                // Indicates that the first part of the multi-part action is done
                $this->globals->set('FLAG', false);
                $again = true;
            }
            else if ($currentState === 'resolvePlunder')
            {
                if (in_array('TemptingTune', $this->argResolvePlunder()['possibleActions']))
                    $again = true;
            }
            else if ($currentState === 'resolvePatch')
            {
                // Only give the player a chance to patch if they have a hammer left!
                $list = (array) $this->globals->get('LIST');
                if (in_array($playerId, $list['availableHammers']))
                {
                    $this->globals->set('FLAG', false);
                    $again = true;
                }
                else
                {
                    $this->notify->all('patchMessage', clienttranslate('${player_name} already used their hammer(s)'), array(
                        'player_id' => $playerId,
                        'player_name' => $this->getPlayerNameById((int) $playerId),
                    ));
                }
            }
        }
        else
            // The player still needs to draw COUNTER > 0 more cards! Draw another!
            $again = true;

        // If $again, then the player is not done completing this action yet. They may need to draw another card, discard card(s), or fix something!
        // Otherwise, safely move on to the next action
        ($again) ? $this->gamestate->nextState('again') : $this->gamestate->nextState('next');
    }
    
    // TODO problem expected: actDraw is verifying that $cardId is in a list of possibleDrawIds but our argResolveFire is giving it possibleToDraw, plus there is a type mismatch. The act is expecting an int, but the arg is giving an array that is the whole card (stemming from a relatively new concept that we should give the front end the full cards not just ids so they can highlight the card properly)
    public function actDrawMultiple(#[IntArrayParam(min: 1, max: 6)] array $cardIds, string $location, bool $exactly = true)
    {
        $currentState = $this->getStateName();
        $argFunction = 'arg' . ucfirst($currentState);
        $args = $this->$argFunction();
        $counter = (int) $this->globals->get('COUNTER');

        $message = '';
        if (!in_array('DrawMultiple', $args['possibleActions']))
            $message = 'actDrawMultiple called, not in possibleMoves';
        if ($cardIds == null)
            $message = "actDrawMultiple called with null cardIds";
        else if (count($cardIds) == 0)
            $message = "actDrawMultiple called with empty cardIds";
        else if ($exactly && count($cardIds) !== $counter)
            $message = "actDrawMultiple called with ${count($cardIds)} cards, expected exactly $counter cards";
        else if (!$exactly && count($cardIds) > $counter)
            $message = "actDrawMultiple called with ${count($cardIds)} cards, expected $counter cards or fewer";
        else if (count($cardIds) !== count(array_count_values($cardIds)))
            $message = "actDrawMultiple called with duplicate cardIds";

        if ($message !== '')
        {
            $cardIdsString = implode(',', $cardIds);
            throw new \BgaSystemException("actDrawMultiple: cardIds: <$cardIdsString>, location: '$location', exactly: $exactly not allowed in state {$this->getStateName()}\n($message)");
        }

        foreach ($cardIds as $cardId)
            $this->actDraw($cardId.'', $location);
    }

    public function actTemptingTune()
    {
        $playerId = $this->gamestate->getActivePlayerList()[0];
        $args = $this->argResolvePlunder(); 
        
        if (!in_array('TemptingTune', $args['possibleActions']))
            throw new \BgaSystemException("actTemptingTune: not allowed right now in state {$this->getStateName()}");

        $card = $this->water->pickCard('deck', $playerId);
        $this->notifyForCardsDrawn(intval($playerId), [$card]);
        $this->bga->playerStats->inc('cards_drawn', 1, (int) $playerId);

        // Give the player a chance to do something if their turn is not done 
        // (when they still need to do their Draw action or they have a second Tempting Tune to resolve)
        ($this->globals->inc('SIRENS_TEMPTING_TUNE', -1) > 0) ? $this->gamestate->nextState('again') : $this->gamestate->nextState('next');
    }

    public function actDiscard(int $cardId)
    {
        // Check that the paramaters are allowed by redirecting to the correct arg function with functional programming technique
        $currentState = $this->getStateName(); 
        $argFunction = 'arg' . ucfirst($currentState);
        $args = $this->$argFunction();

        // Fail the draw if: Discard is not in the arg's possibleActions or the given cardId is wrong
        $message = '';
        if (!in_array('Discard', $args['possibleActions'], true)) 
        {
            $possibleActions = implode(',', $args['possibleActions']);
            $message = "Discard not in possibleActions: <$possibleActions>";
        }
        else if (!in_array((int) $cardId, $args['possibleIdsDiscard'], true))
        {
            $possibleIds = implode(',', $args['possibleIdsDiscard']);
            $message = "CardId given: $cardId, expected to be one of <$possibleIds>";
        }

        if ($message !== '')
            throw new \BgaSystemException("actDiscard: cardId: '$cardId' not allowed in state {$this->getStateName()}\n($message)");
        
        // Proceed now that all input has been verified: Move the indicated card to the discard pile
        $playerId = $this->gamestate->getActivePlayerList()[0];
        $card = $this->water->getCard($cardId);
        $this->notifyForCardsDiscarded(array($card), intval($playerId));
        $this->discard($cardId);
        $this->bga->playerStats->inc('cards_discarded', 1, (int) $playerId);
        
        // Handles specific states
        $again = false;
        if ($this->getStateName() === 'resolveBucket')
        {
            if($this->globals->inc('COUNTER', -1) <= 0)
            {
                // Done with this player's turn!
                // Update FLAG to get it ready for the next helper state
                // TODO when do i really need to reset the FLAG for a new state? Can this be done in the game state that handles player changes?
                $this->globals->set('FLAG', true);
            }
            else
                $again = true;
        }
        else if ($this->getStateName() === 'resolvePatch')
        {
            // Only give the player a chance to patch if they have a hammer left!
            if (in_array($playerId, $this->globals->get('LIST')['availableHammers']))
            {
                $this->globals->set('FLAG', false);
                $again = true; 
            }
            else
            {
                $this->notify->all('patchMessage', clienttranslate('${player_name} already used their hammer(s)'), array(
                    'player_id' => $playerId,
                    'player_name' => $this->getPlayerNameById((int) $playerId),
                ));
            }
        }
        $again ? $this->gamestate->nextState('again') : $this->gamestate->nextState('next');
    }

    public function actDiscardMultiple(#[IntArrayParam(min: 1)] array $cardIds)
    {
        $currentState = $this->getStateName();
        $argFunction = 'arg' . ucfirst($currentState);
        $args = $this->$argFunction();
        $counter = (int) $this->globals->get('COUNTER');

        $message = '';
        if (!in_array('DiscardMultiple', $args['possibleActions']))
            $message = 'actDiscardMultiple called, not in possibleMoves';
        if ($cardIds == null)
            $message = "actDiscardMultiple called with null cardIds";
        else if (count($cardIds) == 0)
            $message = "actDiscardMultiple called with empty cardIds";

        if ($message !== '')
        {
            $cardIdsString = implode(',', $cardIds);
            throw new \BgaSystemException("actDiscardMultiple: cardIds: <$cardIdsString> not allowed in state {$this->getStateName()}\n($message)");
        }

        foreach ($cardIds as $cardId)
            $this->actDiscard($cardId);
    }

    // Handle different types of problems differently (cannon vs breach vs TODO chest)
    // Type is a little confusing it depends on what kind of thing is being described here...
    // For cannons: type will be one of {'1', '2', '3'} to indicate its strength (single, double, or triple)
    // For breaches: type will be the name of the breach, one of {'minor', 'major', 'massive', 'monster'}
    // For chests: type will simply be 'chest'
    public function actPatch(int $cardId, string $type)
    {
        $this->debug("\n\nactPatch: cardId: $cardId, type: $type\n\n");

        // Problem is the kind of thing: 'cannon', 'breach', or 'chest' so we can handle it appropriately (must be one of the keys of $args['possibleToPatch'])
        $problem = 'cannon';
        if ($type === 'chest')
            $problem = $type;
        else if (strlen($type) > 1)
            $problem = 'breach';

        // Safety checks first!
        $args = $this->argResolvePatch();
        $playerId = $this->gamestate->getActivePlayerList()[0];
        $message = '';
        if (!in_array('Patch', $args['possibleActions']))
            $message = 'Patch is not in the possible actions';
        else if (count($args['possibleToPatch']['cannon']) + count($args['possibleToPatch']['breach']) + count($args['possibleToPatch']['chest']) == 0)
            $message = 'There is nothing broken right now that can be patched!';
        else if (!in_array($cardId, ($possibleToPatch = array_column($args['possibleToPatch'][$problem], 'id'))))
        {
            $possibleIds = implode(',', $possibleToPatch);
            $message = "Problem: $problem, Actual cardId: $cardId, Expected to be one of <$possibleIds>";
        }

        if ($message !== '')
            throw new \BgaSystemException("Patch not allowed in state {$this->getStateName()}\n($message)");

        $again = false;
        switch ($problem)
        {
            case 'cannon':
                // All cannons can be fixed with one hammer!
                $this->addToColumn('cannonsColumn', null, $cardId);
                $this->notify->all('actPatch', clienttranslate('${player_name} repaired a ${problemName}'), array(
                    'player_name' => $this->getPlayerNameById((int) $playerId),
                    'player_id' => $playerId,
                    'problemName' => $this->tokens['cannons'][$type], 
                    'card' => $this->cannons->getCard($cardId),
                    'problem' => $problem,
                ));
                $this->bga->tableStats->inc('cannons_repaired', 1);
                break;
            
            case 'breach':
                $scale = $this->tokens['breaches'][$type]['scale'];
                if ($scale == 1)
                {
                    // Good news! We can fix it with just one mallet!
                    $this->breaches->insertCardOnExtremePosition($cardId, 'deck', false);
                    $this->notify->all('actPatch', clienttranslate('${player_name} repaired a ${problemName}'), array(
                        'player_name' => $this->getPlayerNameById((int) $playerId),
                        'player_id' => $playerId,
                        'problemName' => $this->tokens['breaches'][$type]['name'],
                        'card' => $this->breaches->getCard($cardId),
                        'problem' => $problem,
                    ));
                    $this->bga->tableStats->inc('breaches_repaired', 1);
                }
                else
                {
                    // If the breach requires multiple hammers to patch, we need to ask other patching players to assist
                    $again = true;

                    // breachInProgress: id of the breach card
                    // pledgeHammers: a list of hammers pledged (indicated by player id)
                    // pledgeIndex: the index of hammer to seek a pledge from next (indexing availableHammers)
                    $list = (array) $this->globals->get('LIST');
                    $list['breachInProgress'] = $cardId;
                    $list['pledgedHammers'] = [$playerId];
                    $list['pledgeIndex'] = 1;
                    $this->globals->set('LIST', $list);

                    $this->notify->all('actPatchMessage', clienttranslate('${player_name} requests assistance to repair the ${problemName}'), array(
                        'player_id' => $playerId,
                        'player_name' => $this->getPlayerNameById((int) $playerId),
                        'problemName' => $this->tokens['breaches'][$this->breaches->getCard($cardId)['type']]['name'],
                    ));

                    $this->gamestate->setPlayersMultiactive(array($list['availableHammers'][$list['pledgeIndex']]), null, true);
                }
                break;

            case 'chest':
                $this->DbQuery("UPDATE `chests` SET `location`='$playerId' WHERE `chest_id`='$cardId'");
                $this->notify->all('actPatch', clienttranslate('${player_name} busted open a chest'), array(
                    'player_id' => $playerId,
                    'player_name' => $this->getPlayerNameById((int) $playerId),
                    'chest' => ['id' => $cardId, 'value' => 'Backside'],
                    'problem' => $problem,
                ));
                $this->notify->player(intval($playerId), 'actPatchPrivate', clienttranslate('You busted open a chest'), array(
                    'chest' => ['id' => $cardId, 'value' => $this->getUniqueValueFromDB("SELECT `value` FROM `chests` WHERE `chest_id`='$cardId'")],
                    'problem' => $problem,
                ));
                break;
        }
    
        if (!$again)
        {
            $list = (array) $this->globals->get('LIST');
            array_splice($list['availableHammers'], array_search($playerId, $list['availableHammers']), 1);
            $this->globals->set('LIST', $list);
            
            $this->gamestate->setAllPlayersNonMultiactive('next');
        }
        else
            $this->gamestate->nextState('again');
    }

    public function actContributeHammer(bool $contribute)
    {
        // Safety checks
        $args = $this->argResolvePatch();
        $playerId = $this->gamestate->getActivePlayerList()[0];
        $message = '';
        if (!in_array('ContributeHammer', $args['possibleActions']))
            $message = 'ContributeHammer is not in the possible actions';

        if ($message !== '')
            throw new \BgaSystemException("Patch not allowed in state {$this->getStateName()}\n($message)");

        $list = (array) $this->globals->get('LIST');
        $card = $this->breaches->getCard($list['breachInProgress']);
        $scale = $this->tokens['breaches'][$card['type']]['scale']; 
        $problemName = $this->tokens['breaches'][$card['type']]['name'];

        $this->notify->all('actPatchMessage', clienttranslate('${player_name} ${response} contribute their dial towards the ${problemName}'), array(
            'player_id' => $playerId,
            'player_name' => $this->getPlayerNameById((int) $playerId),
            'response' => $contribute ? clienttranslate('will') : clienttranslate('will not'),
            'problemName' => $problemName,
        ));

        // Adjust accordingly
        $again = true;
        $letTheNextPlayerContribute = true;
        if ($contribute)
        {
            $list['pledgedHammers'][] = $playerId;

            if (count($list['pledgedHammers']) == $scale)
            {
                // Yay! We can fix the breach!
                $this->bga->tableStats->inc('breaches_repaired', 1);
                $this->breaches->insertCardOnExtremePosition($card['id'], 'deck', false);
                $card['location'] = 'deck'; // Without this the card doesn't flip to the backside in the animation
                $again = false;
                $letTheNextPlayerContribute = false;

                // Indicate we succeeded and give credit to all players who contributed!
                $this->notify->all('actPatch', clienttranslate('We repaired a ${problemName}'), array(
                    'problemName' => $problemName,
                    'card' => $card, 
                    'problem' => 'breach',
                ));
                foreach ($list['pledgedHammers'] as $id)
                {
                    $this->notify->all('actPatchMessage', clienttranslate('${player_name} helped fix the ${problemName}'), array(
                        'problemName' => $problemName,
                        'player_id' => $id,
                        'player_name' => $this->getPlayerNameById((int) $id),
                    ));
                }

                // Adjust list
                // Remove all the hammers that went towards this breach from availableHammers
                // Remove the LIST elements that pertain to the big breach
                $list['availableHammers'] = array_diff($list['availableHammers'], $list['pledgedHammers']);
                unset($list['breachInProgress']);
                unset($list['pledgedHammers']);
                unset($list['pledgeIndex']);
            }
        }
        // If it is impossible to repair with the remaining available hammers, then indicate patching the breach failed and give the original player another chance
        // The -1 is because pledgeIndex is zero-indexed, if it were one-indexed it wouldn't need the -1
        else if (count($list['pledgedHammers']) + count($list['availableHammers']) - $list['pledgeIndex'] - 1 < $scale)
        {
            $originalPlayerId = $list['availableHammers'][0];
            $this->notify->all('actPatchMessage', clienttranslate('Patching the ${problemName} failed, {player_name} gets a chance to Patch something else.'), array(
                'problemName' => $problemName, 
                'player_id' => $originalPlayerId,
                'player_name' => $this->getPlayerNameById((int) $originalPlayerId),
            ));

            // Adjust LIST
            $list['failedBreaches'][] = $card['id'];
            unset($list['breachInProgress']);
            unset($list['pledgedHammers']);
            unset($list['pledgeIndex']);
            
            $letTheNextPlayerContribute = false;
        }

        // letTheNextPlayerContribute is nearly the same thing as again but not quite:
        // again controls the FSM flow 
        // letTheNextPlayerContribute is a flag for active player control, again isnt quite enough on its own
        if ($letTheNextPlayerContribute)
            $this->gamestate->setPlayersMultiactive(array($list['availableHammers'][++$list['pledgeIndex']]), null, true);
        else if ($again)
            $this->gamestate->setPlayersMultiactive(array($originalPlayerId), null, true);

        // Progress game state either way
        $this->globals->set('LIST', $list);
        $again ? $this->gamestate->nextState('again') : $this->gamestate->setAllPlayersNonMultiactive('next');
    }

    public function actFire()
    {
        $args = $this->argResolveFire();

        $message = '';
        if (!in_array('Fire', $args['possibleActions']))
            $message = 'Fire is not in the possible actions';
        else if (count($args['operableCannons']) == 0)
            $message = 'There are no operable cannons';

        if ($message !== '')
            throw new \BgaSystemException("Fire not allowed in state {$this->getStateName()}\n($message)");

        $this->fireCannons($args['operableCannons']);
        $this->globals->set('FLAG', false);

        // Stats work
        $playerId = $this->gamestate->getActivePlayerList()[0];
        $this->bga->playerStats->inc('fire_turns', 1, (int) $playerId);

        ($this->globals->get('ENEMY_HP') > 0) ? $this->gamestate->nextState('again') : $this->gamestate->nextState('endGame');
    }

    public function actShootYeTreasure(int $cardId, int $cannonId)
    {
        $args = $this->argResolveFire();

        // Fail if: ShootYeTreasure is not in the arg's possibleActions, the given cardId is invalid, or the given cannonId is invalid
        // No need to check if the given card is a treasure because 'possibleIdsDiscard' from args will only be viable treasure cards
        $message = '';
        if (!in_array('ShootYeTreasure', $args['possibleActions'], true)) 
        {
            $possibleActions = implode(',', $args['possibleActions']);
            $message = "ShootYeTreasure not in possibleActions: <$possibleActions>";
        }
        else if (!in_array($cardId . '', array_column($args['possibleDiscard'], 'id'), true))
        {
            $possibleIds = implode(',', array_column($args['possibleDiscard'], 'id'));
            $message = "CardId given: $cardId, expected to be one of <$possibleIds>";
        }
        else if (!in_array($cannonId, $args['operableCannons']))
            $message = "You must choose a cannon in the Cannons Column";
        else if (in_array($cannonId, $this->globals->get('LIST')))
            $message = "You have already activated this cannon. Please choose one you have not activated yet";

        if ($message !== '')
            throw new \BgaSystemException("ShootYeTreasure: cardId: '$cardId' not allowed in state {$this->getStateName()}\n($message)");

        // Actually execute the action now that we have verified the input
        // If it was a miss, mark that the cannon was activated (if successful, it was marked as activated by fireCannons)
        $this->discard($cardId);
        $this->notifyForCardsDiscarded(array($this->water->getCard($cardId)), intval($this->getActivePlayerId()), 'discard', false);
        $this->fireCannons(array($cannonId), true);

        // Stats work
        $playerId = (int) $this->gamestate->getActivePlayerList()[0];
        $this->bga->playerStats->inc('shoot_ye_treasure', 1, $playerId);
        $this->bga->playerStats->inc('cards_discarded', 1, $playerId);

        ($this->globals->get('ENEMY_HP') > 0) ? $this->gamestate->nextState('again') : $this->gamestate->nextState('endGame');
    }

    public function actPlayCard(int $cardId)
    {
        $args = $this->argPlayCard();

        // Fail if actPlayCard is not allowed or the card in question is not viable
        $message = '';
        if (!in_array('PlayCard', $args['possibleActions']))
        {
            $possibleActions = implode(',', $args['possibleActions']);
            $message = "PlayCard not in possibleActions: <$possibleActions>";
        }
        else if (!in_array($cardId, array_column($args['validPlays'], 'id')))
        {
            $possibleIds = implode(',', array_column($args['validPlays'], 'id'));
            $message = "CardId given: $cardId, expected to be one of <$possibleIds>";
        }

        if ($message !== '')
            throw new \BgaSystemException("playCard: item: $cardName, sourcePlayer: $sourcePlayer not allowed in state {$this->getStateName()}\n($message)");


        // If no additional information is required then immediately play the card!
        if (true)
        {
            $this->playCard($cardId);
            $this->gamestate->setPlayerNonMultiactive($this->globals->get('PREVIOUS_PLAYER'), 'next');  
        }
        // Additional information is required to play the card
        else
        {
            $list = (array) $this->globals->get('LIST');
            $list['playCardInfo'] = array('id' => $cardId, 'name' => '', 'input' => array());
            $this->globals->set('LIST', $list);
            $this->gamestate->nextState('again');
        }
    }

    public function actContributeInformation(int $information)
    {
        $args = $this->argPlayCard();

        $message = '';
        if (!in_array('ContributeInformation', $args['possibleMoves']))
            $message = 'ContributeInformation not in possible moves';
        else if (!in_array($information, $args['possibleValues']))
        {
            $expectedValues = implode(',', $args['possibleValues']);
            $message = "Value given: $information, Expected to be one of: <$expectedValues>";
        }
        
        if ($message !== '')
            throw new \BgaSystemException("ContributeInformation Value of $information not allowed in state {$this->getStateName()}\n($message)");

        // Update the list so it has this new information
        $list = (array) $this->globals->get('LIST');
        $list['playCardInfo']['input'][] = $information;
        $this->globals->set('LIST', $list);

        // If we have all of the required info then resolve the card play, else repeat!
        $nextAction = 'again';
        if (count($list['playCardInfo']['input']) > 100)
        {
            $nextAction = 'next';
            $this->playCard($list['playCardInfo']['id']);
        }

        // TODO If we need input from a different player we need to give them activeplayer
        $this->gamestate->nextState($nextAction);
    }

    #[CheckAction(false)]
    public function actPlayChest(int $chestId, #[IntArrayParam(min: 1, max: 2)] array $cardIds = null)
    {
        // Check that it is possible to play this chest
        $playerId = $this->getCurrentPlayerId();
        $chest = $this->getNonEmptyObjectFromDB("SELECT `chest_id` id, `location`, `value` FROM `chests` WHERE `chest_id`='$chestId'");
        if ($chest['location'] !== $playerId)
            throw new UserException("You cannot play a chest you don't have");

        unset($chest['location']);

        switch ($chest['value'])
        {
            case 'ExtraCannon':
                $cannon = $this->getObjectFromDB("SELECT `card_id` id, `card_type` type FROM `cannon` WHERE `card_type`='1' AND `card_location`='deck'");
                $cannon['location'] = 'cannonsColumn';
                $this->addToColumn($cannon['location'], null, $cannon['id']);
                $die = ['id' => $cannon['id'], 'color' => 'Cannon'.$cannon['type'], 'face' => $this->getUniqueValueFromDB("SELECT `value` FROM `dice` WHERE `die_id`='{$cannon['id']}'")];
                $this->notify->all('actPlayChest', clienttranslate('${player_name} played a chest giving us an Extra Single Cannon'), array(
                    'player_id' => $playerId,
                    'player_name' => $this->getPlayerNameById((int) $playerId),
                    'chest' => $chest,
                    'cannon' => $cannon,
                    'die' => $die,
                ));

                // This resends the arg function data (potentially allowing a player to instantly select fire on their dial or fire the cannon)
                $this->gamestate->nextState('again');
                break;

            case 'Upgrade':
                if ($cardIds == null || count($cardIds) != 1)
                    throw new UserException("Must choose one cannon to upgrade");
                $cannonId = $cardIds[0];
                $cannon = $this->getObjectFromDB("SELECT `card_id` id, `card_type` type, `card_location` location, `card_location_arg` FROM `cannon` WHERE `card_id`='$cannonId'");
                if ($cannon == null)
                    throw new UserException("No such cannon to upgrade");
                else if ($cannon['location'] === 'deck')
                    throw new UserException("Must choose a cannon in the Breaches Column or Cannon Column");
                else if ($cannon['type'] === '3')
                    throw new UserException(clienttranslate("Cannot upgrade a Triple-Shot Cannon"));

                // Get the id of an available cannon of one higher strength
                // Check for the unlikely edge case where there is no such cannon card available (they could have 3 doubles and a single, impossible to get a fourth double)
                $newType = intval($cannon['type']) + 1;
                $possibleCannons = $this->getCollectionFromDB("SELECT `card_id` FROM `cannon` WHERE `card_location`='deck' AND `card_type`='$newType'");
                if (count($possibleCannons) == 0)
                    throw new UserException(clienttranslate("No more {$this->tokens['cannons'][$newType]} available"));
                $newCannonId = array_keys($possibleCannons)[0];

                $this->cannons->moveCard($cannonId, 'deck');
                $this->cannons->moveCard($newCannonId, $cannon['location'], $cannon['card_location_arg']);

                $die = ['id' => $newCannonId, 'color' => 'Cannon'.$newType, 'face' => $this->getUniqueValueFromDB("SELECT `value` FROM `dice` WHERE `die_id`='$newCannonId'")];
                //unset($cannon['card_location_arg']);
                $this->notify->all('actPlayChest', clienttranslate('${player_name} played a chest to upgrade a cannon'), array(
                    'player_id' => $playerId,
                    'player_name' => $this->getPlayerNameById((int) $playerId),
                    'chest' => $chest,
                    'oldCannon' => $cannon,
                    'newCannon' => $this->cannons->getCard($newCannonId),
                    'newDie' => $die,
                ));
                break;

            case '1Reroll':
            case '2Rerolls':
                if ($this->gamestate->getCurrentMainState()['name'] !== 'resolveFire')
                    throw new UserException('Must be in Resolve Fire state');
                else if (!in_array('ShootYeTreasure', $this->argResolveFire()['possibleActions'], true))
                    throw new UserException('Must be able to reroll a cannon miss');
                else if ($cardIds == null || count($cardIds) == 0)
                    throw new UserException('Must select a cannon to reroll');
                else if (count($cardIds) > (int) $chest['value'][0])
                    throw new UserException('Too many cannons selected');
                $operableCannons = array_keys($this->getNonEmptyCollectionFromDB("SELECT `card_id` FROM `cannon` WHERE `card_location`='cannonsColumn'"));
                if (count(array_diff($cardIds, $operableCannons)) > 0)
                    throw new UserException('Must choose cannons in the cannons column');
                else if (count(array_diff($cardIds, $this->globals->get('LIST'))) != count($cardIds))
                    throw new UserException('Cannot reroll a cannon that has already been rerolled');

                $this->notify->all('actPlayChest', clienttranslate('${player_name} played a chest to reroll cannon(s)'), array(
                    'player_id' => $playerId,
                    'player_name' => $this->getPlayerNameById((int) $playerId),
                    'chest' => $chest,
                ));
                $this->fireCannons($cardIds, true);

                // Must re-enter the resolveFire state to resend updated args (now the active player cant select a rerolled die, maybe they cant even reroll a die anymore)
                $this->gamestate->nextState('again');
                break;

            default:
                throw new UserException("This chest does not play");
        }

        // If we made it this far, it was a huge success and we must now remove the chest from the players supply
        // We'll arbitrarily call -10 the used chests pile, it could be anything less than -3 but wanted a decent gap to avoid confusion
        $this->DbQuery("UPDATE `chests` SET `location`='-10' WHERE `chest_id`='$chestId'");
    }

    #[CheckAction(false)]
    public function actFlipChest(int $chestId)
    {
        // Check that it is possible to play this chest
        $playerId = $this->getCurrentPlayerId();
        if ($this->isSpectator())
            throw new UserException("Spectators cannot perform this action");
        $chest = $this->getNonEmptyObjectFromDB("SELECT `chest_id` id, `location`, `value`, `hidden` FROM `chests` WHERE `chest_id`='$chestId'");
        if ($chest['location'] !== $playerId)
            throw new UserException("You cannot play a chest you don't have");

        $initialSide = $chest['hidden'];
        $newSide = !$initialSide;
        if ($newSide)
            $chest['value'] = 'Backside';

        $sqlValue = $newSide ? 1 : 0;
        $chest['hidden'] = $sqlValue.'';
        $this->DbQuery("UPDATE `chests` SET `hidden`='$sqlValue' WHERE `chest_id`='$chestId'");

        $message = $newSide ? clienttranslate('${player_name} hid a revealed chest') :
            clienttranslate('${player_name} revealed that they have a ${chest_value} Chest');
        $this->notify->all('actFlipChest', $message, array(
                    'player_id' => $playerId,
                    'player_name' => $this->getPlayerNameById((int) $playerId),
                    'chest' => $chest,
                    'chest_value' => $chest['value'],
        ));
    }


    public function actPass()
    {
        $state = $this->gamestate->getCurrentMainStateId();
        // Passing is complicated when you add drawing from the Skullsairs stash into the mix (especially with the already complicated action of firing)
        if ($state === STATE_RESOLVE_FIRE && $this->globals->get('COUNTER') > 0)
        {
            // We need to distinguish between two possible passes: 
            //   1. A pass to forgo shooting treasure (and move on to selecting treasure from the stash)
            //   2. A pass to forgo selecting treasure from the stash (and move on to the next state)
            $args = $this->argResolveFire();
            if (in_array('ShootYeTreasure', $args['possibleActions']))
            {
                // We adjust the LIST to indicate to argResolveFire what part of the fire action we need to do now
                $activeCannons = array_keys($this->getCollectionFromDB("SELECT `card_id` FROM `cannon` WHERE `card_location`='cannonsColumn'"));
                $this->globals->set('LIST', $activeCannons);
                $this->gamestate->nextState('again');
                return null;
            }
        }   
        
        if ($state === STATE_PLAY_CARD)
            $this->gamestate->setPlayerNonMultiactive($this->globals->get('PREVIOUS_PLAYER'), 'next');  
        else
        {
            // Most common pass logic: Resets all globals
            $this->globals->set('FLAG', true);
            $this->globals->set('COUNTER', 0);
            $this->globals->set('LIST', []);
            $this->globals->set('SIRENS_TEMPTING_TUNE', 0);
            $this->gamestate->nextState('next');
        }
    }
    
    public function argDeclareDial()
    {
        $possibleActions =  ['bucket', 'plunder'];

        $chestCount = count($this->getCollectionFromDB("SELECT `chest_id` FROM `chests` WHERE `location`='0'"));
        if ($this->breaches->countCardInLocation('breachesColumn') + $this->cannons->countCardInLocation('breachesColumn') + $chestCount > 0)
            array_push($possibleActions, 'patch');
        
        if ($this->cannons->countCardInLocation('cannonsColumn') > 0)
            array_push($possibleActions, 'fire');

        return [
            'possibleActions' => $possibleActions, 
            'screech' => $this->globals->get('SIRENS_SCREECH'),
        ];
    }

    public function argResolveBucket()
    {
        // Indicates which action the player needs to do right now (True for draw, false for discard)
        $flag = $this->globals->get('FLAG'); 

        // location is for fact checking move validity
        // possibleIds is for fact checking move validity (front and backend)
        // possible actions is another layer to control what order actions occur in
        $args = ['location' => 'waterColumn'];

        // We only really need the card ids, all the other info is not necessary
        if ($flag)
            $args['possibleIdsDraw'] = array_keys($this->water->getCardsInLocation('waterColumn'));
        else
            $args['possibleIdsDiscard'] = array_keys($this->water->getPlayerHand($this->getActivePlayerId()));

        $args['nbr'] = $this->globals->get('COUNTER');
        $args['possibleActions'] = [$flag ? 'Draw' : 'Discard'];
        if ($args['nbr'] == 2)
            $args['possibleActions'][] = $flag ? 'DrawMultiple': 'DiscardMultiple';

        // We're creating the perfect balance of simplicity and informative descriptionmyturn
        // descriptionmyturn = '${you} must ${verb} ${nbr} card(s)${ending}'
        $args['verb'] = $flag ? 'draw' : 'discard';
        $args['ending'] = $flag ? ' from the Water Column' : '';
        
        return $args;
    }

    public function argResolvePlunder()
    {
        $activePlayer = $this->globals->get('PREVIOUS_PLAYER');
        $args = [];

        // Determine if the player may Tempting Tune: 
        //   (is Tempting Tune active AND have they finished their plundering action AND is this the last player to resolve a plunder action?
        $canTemptingTune = false;
        if ($this->globals->get('SIRENS_TEMPTING_TUNE') > 0 && $this->globals->get('COUNTER') <= 0)
        {
            $plunderers = array_keys($this->getCollectionFromDB("SELECT `player_id` FROM `player` WHERE `dial_value`='plunder' ORDER BY `custom_order`"));
            if ($activePlayer === $plunderers[count($plunderers) - 1] && count($plunderers) > $this->water->countCardInLocation('treasureColumn'))
                $canTemptingTune = true;
        }
        if ($canTemptingTune)
        {
            $args['possibleActions'] = ['TemptingTune', 'Pass'];
            $nbr = $this->globals->get('SIRENS_TEMPTING_TUNE');
            $args['message'] = "may draw up to $nbr card(s) from the Water Deck with Tempting Tune";
            $args['possibleIdsDraw'] = [$this->water->getCardOnTop('deck')['id']];
        }
        else
        {
            $args['possibleActions'] = ['Draw'];
            $args['location'] = 'treasureColumn';
            $args['possibleIdsDraw'] = array_keys($this->water->getCardsInLocation('treasureColumn'));
            $args['message'] = 'must draw 1 card from the Treasure Column';
        }

        return $args;
    }

    public function argResolvePatch()
    {
        // Indicates which action the player needs to do right now (True for draw/discard 1, false for patch)
        $flag = $this->globals->get('FLAG'); 
        $list = (array) $this->globals->get('LIST');

        $args = [];
        $args['possibleActions'] = [];
        if ($flag)
        {
            $args['possibleActions'] = ['Draw', 'Discard'];
            $args['actiondescription'] = clienttranslate('draw a card from the Water Deck or Discard a card from your hand');
            
            $topCard = $this->water->getCardOnTop('deck');
            $args['possibleIdsDraw'] = [intval($topCard['id'])];
            $args['possibleIdsDiscard'] = array_keys($this->water->getPlayerHand($this->gamestate->getActivePlayerList()[0]));
        }
        else if (!array_key_exists('breachInProgress', $list))
        {
            $args['possibleActions'] = ['Patch'];
            // TODO come up with something better for this actiondescription...
            $args['actiondescription'] = clienttranslate('use your hammer to Patch');
            
            $cannons = array_values($this->cannons->getCardsInLocation('breachesColumn'));
            $breaches = array_values($this->breaches->getCardsInLocation('breachesColumn'));
            $chests = array_map(fn($id) => ['id' => $id, 'value' => 'Backside'], array_keys($this->getCollectionFromDB("SELECT `chest_id` FROM `chests` WHERE `location` = '0'")));

            // Filter out the breaches that have failed or are too big for the current number of hammers
            $breaches = array_values(array_filter($breaches, function($card, $key) {
                return !in_array($card['id'], $this->globals->get('LIST')['failedBreaches']) &&
                    $this->tokens['breaches'][$card['type']]['scale'] <= count($this->globals->get('LIST')['availableHammers']); 
            }, ARRAY_FILTER_USE_BOTH));

            $args['possibleToPatch'] = ['cannon' => $cannons, 'breach' => $breaches, 'chest' => $chests];
        }
        else
        {
            $args['possibleActions'] = ['ContributeHammer'];
            $args['card'] = $this->cannons->getCard($this->globals->get('LIST')['breachInProgress']);
            $args['actiondescription'] = clienttranslate('Do you want to use your hammer to help fix this breach?');
        }

        $args['location'] = $flag ? 'deck' : 'breachesColumn';
        
        return $args;
    }

    public function argResolveFire()
    {
        $args = [];
        $flag = $this->globals->get('FLAG');
        $activePlayer = $this->getActivePlayerId();
        
        $operableCannons = $this->getNonEmptyCollectionFromDB("SELECT `card_id` id, `card_type`, `card_type_arg` FROM `cannon` WHERE `card_location`='cannonsColumn'");
        $args['operableCannons'] = array_keys($operableCannons);

        // First action of fire action: Fire all cannons!
        if ($flag)
        {
            $args['possibleActions'] = ['Fire'];
            $args['instruction'] = clienttranslate('must fire');
            return $args;
        }

        $treasure = array_keys($this->getCollectionFromDB("SELECT `card_id` FROM `water` WHERE `card_location`='hand' AND `card_location_arg`='$activePlayer' AND `card_type` != 'clearWater'"));
        // All the cannons that have successfully hit or already been rerolled
        $alreadyActivated = (array) $this->globals->get('LIST');
        
        // nbr indicates how many more times the player can shoot their treasure
        // This is either the number of treasure cards they have or the number of active cannons they haven't re-rolled yet, whichever is less
        $canBeRerolledNbr = count($args['operableCannons']) - count($alreadyActivated);
        $nbr = min(count($treasure), $canBeRerolledNbr);

        // Of course chests make it more complicated... if anyone has a chest and a cannon missed we allow ShootYeTreasure to give an opportunity for playing the reroll cannon chests
        $someoneHasAChest = false;
        foreach (array_values($this->getObjectListFromDB("SELECT `chest_id`, `location` FROM `chests`", true)) as $chestLocation)
        {
            if (intval($chestLocation) > 0)
            {
                $someoneHasAChest = true;
                break;
            }
        }

        // If nbr > 0, then the player must be given a chance to Shoot Ye Treasure
        if ($nbr > 0 || ($someoneHasAChest && $canBeRerolledNbr > 0))
        {
            $notYetActivated = [];
            foreach (array_diff(array_keys($operableCannons), $alreadyActivated) as $id)
                $notYetActivated[] = $operableCannons[$id];

            $args['possibleActions'] = ['ShootYeTreasure', 'Pass'];
            $args['possibleDiscard'] = array_values($this->water->getCards($treasure));
            $args['possibleToFireCannons'] = $notYetActivated;
            $args['instruction'] = clienttranslate("may shoot ye treasure up to $nbr times");
            return $args;
        }
        
        // Skullsairs stash: If they should and can draw from the Skullsairs' stash because damage was done this turn
        // TODO Make sure this condition makes sense? I think COUNTER needs to have the number of damage dealt this turn, and we must allow the player to draw up to that number from the skullsairs stash (e.g. make sure COUNTER isnt used for anything else during the fire action so it doesnt get muddied)
        if (($nbr = $this->globals->get('COUNTER')) > 0 && count($cards = $this->water->getCardsInLocation('skullsairsStash')) > 0)
        {
            // If they are supposed to draw more cards than the stash currently has, then you can draw at most the number of cards in the stash
            $nbr = min($nbr, count($cards));

            $args['possibleActions'] = ['Draw', 'DrawMultiple', 'Pass'];
            $args['instruction'] = "may draw up to $nbr card(s) from the Skullsairs' Stash";
            $args['possibleToDraw'] = array_values($cards);
            $args['nbr'] = $nbr;
            $args['location'] = 'skullsairsStash';
            return $args;
        }

        // Everything that could be done was done, and the player must now pass.
        $args['possibleActions'] = ['Pass'];
        $args['instruction'] = clienttranslate('must pass');
        return $args;
    }

    public function argPlayCard()
    {
        $args = [];
        $args['possibleActions'] = ['Pass'];
        $args['validPlays'] = array(); 

        $playerId = $this->globals->get('PREVIOUS_PLAYER');
        $hand = $this->water->getPlayerHand($playerId);

        // TODO Eventually trigger needs to be able to handle the other 3 cases
        $trigger = $this->getUniqueValueFromDB("SELECT `dial_value` FROM `player` WHERE `player_id`='$playerId'");
        $trigger = "resolve $trigger";
    
        // Determine which cards are playable right now
        foreach ($hand as $id => $details)
        {
            // If this item has a trigger AND that trigger contains trigger (contains to account for the ones with multiple triggers separated by ' OR ')
            // TODO Add a condition to check that the card specific conditons are met
//          if (key_exists('trigger', $this->tokens['waterDeck'][$details['type']]) 
//              && str_contains($this->tokens['waterDeck'][$details['type']]['trigger'], $trigger))
            if (($cardsTrigger = $this->tokens['waterDeck'][$details['type']]['trigger'] ?? false) &&
                (str_contains($cardsTrigger, $trigger) || $cardsTrigger === 'resolve dial'))
            {
                $args['validPlays'][] = ['id' => $id, 'name' => $this->tokens['waterDeck'][$details['type']]['name']];
            }
        }

        if (count($args['validPlays']) > 0)
            $args['possibleActions'][] = 'PlayCard';
        
        return $args;
    }

    /**
     * Compute and return the current game progression.
     *
     * The number returned must be an integer between 0 and 100.
     *
     * This method is called each time we are in a game state with the "updateGameProgression" property set to true.
     *
     * @return int
     * @see ./states.inc.php
     */
    public function getGameProgression()
    {
        // How close the enemy is to being defeated vs how close the ship is to sinking
        $enemyDefeatedProgress = (6 - $this->globals->get('ENEMY_HP')) / 6 * 100;
        $shipSankProgress = ($this->globals->get('THRESHOLD_LEVEL') - 1) / 4 * 100;

        // Report whichever end condition is closer (greater value)
        return round(max($enemyDefeatedProgress, $shipSankProgress));
    }

    /**
     * Migrate database.
     *
     * You don't have to care about this until your game has been published on BGA. Once your game is on BGA, this
     * method is called everytime the system detects a game running with your old database scheme. In this case, if you
     * change your database scheme, you just have to apply the needed changes in order to update the game database and
     * allow the game to continue to run with your new version.
     *
     * @param int $from_version
     * @return void
     */
    public function upgradeTableDb($from_version)
    {
//       if ($from_version <= 1404301345)
//       {
//            // ! important ! Use DBPREFIX_<table_name> for all tables
//
//            $sql = "ALTER TABLE DBPREFIX_xxxxxxx ....";
//            $this->applyDbUpgradeToAllDB( $sql );
//       }
//
//       if ($from_version <= 1405061421)
//       {
//            // ! important ! Use DBPREFIX_<table_name> for all tables
//
//            $sql = "CREATE TABLE DBPREFIX_xxxxxxx ....";
//            $this->applyDbUpgradeToAllDB( $sql );
//       }
    }

    /*
     * Gather all information about current game situation (visible by the current player).
     *
     * The method is called each time the game interface is displayed to a player, i.e.:
     *
     * - when the game starts
     * - when a player refreshes the game page (F5)
     */
    protected function getAllDatas(): array
    {
        $result = [];

        // WARNING: We must only return information visible by the current player.
        $currentPlayerId = (int) $this->getCurrentPlayerId();
        $result['currentPlayer'] = $currentPlayerId;

        // Get information about players.
        // NOTE: you can retrieve some extra field you added for "player" table in `dbmodel.sql` if you need it.
        $result['players'] = $this->getCollectionFromDb('SELECT `player_id` `id`, `player_score` `score`, `player_color` `color` FROM `player` ORDER BY `custom_order`');

        // Hand size and chest size for player panels...
        $chestCounts = $this->getDoubleKeyCollectionFromDB("SELECT `location`, `chest_id` FROM `chests`");
        foreach (array_keys($result['players']) as $id)
        {
            $result['players'][$id]['handSize'] = $this->water->countCardInLocation('hand', $id);
            $result['players'][$id]['chestSize'] = array_key_exists($id.'', $chestCounts) ? count($chestCounts[$id.'']) : 0;
        }

        // Dials!
        // Tell the client what dials to place where, and what value they should display
        // This is a bit trickier than it sounds. We have to be careful not to tell the client more than the player should know at the current moment. This means hiding the value of the dial of other players if it is too early (or if the sirens' screech attack is active)
        $dialsInfo = $this->getCollectionFromDb('SELECT `player_id` `id`, `dial_location`, `dial_value` FROM `player` ORDER BY `custom_order`');
        $dials = [];
        foreach ($dialsInfo as $id => $details)
        {
            $stateId = $this->gamestate->getCurrentMainStateId();
            
            // Handle current player correctly: Always show the value, except only show backside after they declared and before it is revealed
            if ($id == $currentPlayerId)
            {
                $dial = ['id' => $details['id'], 'dial_location' => $details['dial_location'], 'dial_value' => $details['dial_value']];

                // Show the backside after the current player has declared but we haven't revealed dials yet (it is still upside down on the table)
                $haveAlreadyDeclared = $dial['dial_location'] !== 'player';
                if (($stateId == STATE_DECLARE_DIAL || $stateId == STATE_DECLARE_DIAL_HELPER) && $haveAlreadyDeclared)
                    $dial['dial_value'] = 'backside';

                $dials[] = $dial;
            }
            // If we have not revealed dials yet, hide the value of the other players' dials
            else if ($stateId < STATE_REVEAL_DIAL)
                $dials[] = ['id' => $details['id'], 'dial_location' => $details['dial_location'], 'dial_value' => 'backside'];  
            // Else reveal all info (we are either currently in or past STATE_REVEAL_DIAL, so dial values and locations are all known at this point
            else 
                $dials[] = ['id' => $details['id'], 'dial_location' => $details['dial_location'], 'dial_value' => $details['dial_value']];
        }
        $result['dials'] = $dials;
        
        // Gather all information about current game situation (visible by player $currentPlayerId).
        $globals['enemy'] = $this->globals->get('ENEMY');
        $globals['enemyHP'] = $this->globals->get('ENEMY_HP');
        $globals['threshold'] = $this->globals->get('THRESHOLD_LEVEL');
        if ($globals['threshold'] > 4) 
            $globals['threshold'] = 4;
        $globals['permanentBreaches'] = $this->globals->get('PERMANENT_BREACHES');
        $globals['firstMate'] = $this->globals->get('FIRST_MATE');

        if ($globals['enemy'] === 'Shark')
            $globals['specialLocation'] = $this->water->countCardInLocation('sharksBelly'); 
        else if ($globals['enemy'] === 'Sirens')
            $globals['screech'] = $this->globals->get('SIRENS_SCREECH');
        else if ($globals['enemy'] === 'Skullsairs')
            $globals['specialLocation'] = $this->water->getCardsInLocation('skullsairsStash', null, 'location_arg'); //$this->water->getCardOnTop('skullsairsStash'); 
        // TODO Should we only display the top card? Or should we display all the cards in a faceup slightly messy discard deck so you mostly see the top card but see the edges of some other ones to get a sense of how full the pile is

        $result['globals'] = $globals;

        // Cards in the discard deck
        $discardDeck = array();
        foreach ($this->water->getCardsInLocation('discard') as $id => $details)
            $discardDeck[] = ['id' => $id, 'type' => 'backside', 'type_arg' => 0];
        $result['discardDeck'] = $discardDeck;

        // NOTE: I had to reverse the cards sent to columns to get the proper order! Keep an eye on this...
        // Cards in the waterColumn, either 'backside' or a clear water
        // It is important we only tell the client backside or face up clear water. Anything more would be revealing more info than we should,
        // telling them information hidden to the players (known to the backend of course)
        // TODO Actually we might be telling them more than we want by showing the card_type_arg... Do we need to obfuscate this?
        $waterColumn = array();
        $cards = $this->getCollectionFromDB("SELECT `card_id`, `card_face_up`, `card_type_arg`, `card_location_arg` FROM `water` WHERE `card_location`='waterColumn' ORDER BY `card_location_arg`");
        foreach ($cards as $id => $details)
        {
            if ($details['card_face_up'] === "1")
                $waterColumn[$id] = ['id' => $id, 'type' => 'clearWater', 'type_arg' => $details['card_type_arg']];
            else
                $waterColumn[$id] = ['id' => $id, 'type' => 'backside', 'type_arg' => 0];
        }
        $result['waterColumn'] = array_reverse(array_values($waterColumn));

        // We can tell the client all details of the treasureColumn, breachColumn, and cannonsColumn
        // since all cards in these locations are known. We are not revealing any info the players should not have.

        // Treasure column
        $result['treasureColumn'] = array_reverse($this->water->getCardsInLocation('treasureColumn', null, 'location_arg'));

        // Breaches
        $result['breaches'] = array_reverse($this->breaches->getCardsInLocation('breachesColumn', null, 'location_arg'));

        // Cannons
        $result['bustedCannons'] = array_reverse($this->cannons->getCardsInLocation('breachesColumn', null, 'location_arg'));
        $result['operationalCannons'] = array_reverse($this->cannons->getCardsInLocation('cannonsColumn', null, 'location_arg'));
        
        // This player's hand
        $result['hand'] = $this->water->getPlayerHand($currentPlayerId);
        
        // Deck info
        $result['deckCount'] = [
            'water' => $this->water->countCardInLocation('deck'),
            'breaches' => $this->breaches->countCardInLocation('deck'),
            'cannons' => $this->cannons->countCardInLocation('deck'),
        ];

        // Cannon dice  
        $diceInfo = $this->getCollectionFromDB("SELECT `die_id`, `type`, `value` FROM `dice`");
        foreach (['busted', 'operational'] as $cannonType)
        {
            $dice = [];
            foreach ($result[$cannonType . 'Cannons'] as $card)
            {
                $dice[] = ['id' => $card['id'], 'color' => 'Cannon' . $diceInfo[$card['id']]['type'], 'face' => $diceInfo[$card['id']]['value']];
            }
            $result[$cannonType . 'Dice'] = $dice;
        }

        // Enemy dice
        $dice = [];
        foreach ($diceInfo as $id => $details)
        {
            switch ($details['type'])
            {
                case 'special': 
                    $dice[] = ['id' => $id, 'color' => $result['globals']['enemy'], 'face' => $details['value']];
                    break;

                case 'basic':
                    $dice[] = ['id' => $id, 'color' => 'Basic', 'face' => $details['value']];
                    break;
            }
        }
        $result['attackDice'] = $dice;

        $result['chests'] = [
            'breachesColumn' => array(),
            'revealed' => array(),
        ];
        $result['myChests'] = array();
        $allChests = array();

        foreach ($this->getCollectionFromDB("SELECT `chest_id` id, `location`, `value`, `hidden` FROM `chests`") as $id => $details)
        {
            // Setup the allChests for end game displaying
            $allChests[] = $details;

            // Location 0 = chests in breaches column
            if ($details['location'] == 0)
                $result['chests']['breachesColumn'][] = ['id' => $id, 'value' => 'Backside'];
            // Location === $currentPlayerId are chests the player claimed
            else if ($details['location'] === $currentPlayerId . '')
                $result['myChests'][] = ['id' => $id, 'value' => $details['value'], 'hidden' => $details['hidden']];
            // Location > 0 are player chests
            else if (intval($details['location']) > 0)
            {
                if ($details['hidden'])
                    $result['chests']['revealed'][] = ['id' => $id, 'value' => 'Backside', 'location' => $details['location']];
                else
                    $result['chests']['revealed'][] = ['id' => $id, 'value' => $details['value'], 'location' => $details['location']];
            }
        }

        // Developer Help: (may want to delete or comment for final version)
        $result['constants'] = get_defined_constants(true)['user'];

        // Straight from the docs on how to handle end game scoring (https://en.doc.boardgamearena.com/BgaScoreSheet)
        $result['endScores'] = null;
        $result['otherHands'] = null;
        $result['allChests'] = null;
        if (intval($this->gamestate->getCurrentMainStateId()) >= STATE_END_GAME_SCORING)
        {
            $result['endScores'] = $this->getEndScores();
            $result['otherHands'] = array();
            $result['allChests'] = $allChests;
            
            foreach (array_keys($result['players']) as $id)
            {
                if ($id !== $currentPlayerId)
                    $result['otherHands'][$id] = $this->water->getPlayerHand($id);  
            }
        }

        return $result;
    }

    /**
     * Returns the game name.
     *
     * IMPORTANT: Please do not modify.
     */
    protected function getGameName()
    {
        return "weresinking";
    }

    /**
     * This method is called only once, when a new game is launched. In this method, you must setup the game
     *  according to the game rules, so that the game is ready to be played.
     */
    protected function setupNewGame($players, $options = [])
    {
        // Set the colors of the players with HTML color code. The default below is red/green/blue/orange/brown. The
        // number of colors defined here must correspond to the maximum number of players allowed for the gams.
        $gameinfos = $this->getGameinfos();
        $default_colors = $gameinfos['player_colors'];

        foreach ($players as $player_id => $player) 
        {
            // Now you can access both $player_id and $player array
            $query_values[] = vsprintf("('%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s')", [
                $player_id,
                array_shift($default_colors),
                $player["player_canal"],
                addslashes($player["player_name"]),
                addslashes($player["player_avatar"]),
                // My custom additions: custom_order, dial_value, and dial_location
                $player_id,
                'bucket',
                'player',   
            ]);
        }

        // Create players based on generic information.
        //
        // NOTE: You can add extra field on player table in the database (see dbmodel.sql) and initialize
        // additional fields directly here.
        static::DbQuery(
            sprintf(
                "INSERT INTO player (player_id, player_color, player_canal, player_name, player_avatar, custom_order, dial_value, dial_location) VALUES %s",
                implode(",", $query_values)
            )
        );

        static::DbQuery('UPDATE `player` SET custom_order=player_no');

        $this->reattributeColorsBasedOnPreferences($players, $gameinfos["player_colors"]);
        $this->reloadPlayersBasicInfos();
        
        $this->initStats();

        // Init global values with their initial values.
        // Dummy content.
        $this->setGameStateInitialValue("my_first_global_variable", 0);
        
        // Select this game's Enemy:        
        $enemyNumber = $this->tableOptions->get(100);
        if ($enemyNumber === 5)
            $enemyNumber = \bga_rand(1,4);
        $enemies = [1=>'Kraken', 2=>'Shark', 3=>'Sirens', 4=>'Skullsairs'];
        $this->globals->set('ENEMY', $enemies[$enemyNumber]);
        $this->bga->tableStats->set('enemy', $enemyNumber - 1);

        // Initialize globals   
        // Basic universal info
        $this->globals->set('ENEMY_HP', 6);
        $this->globals->set('THRESHOLD_LEVEL', 1);
        $this->globals->set('PERMANENT_BREACHES', 0);
        $this->globals->set('FIRST_MATE', (int) array_keys($players)[0]);

        // Less obvious behind the scenes stuff 
        $this->globals->set('PREVIOUS_PLAYER', 'none');
        $this->globals->set('COUNTER', 0);
        $this->globals->set('FLAG', true);
        $this->globals->set('LIST', []); 
        
        // Lingering enemy effects are currently in effect iff their value is positive 
        // Ones with multiplicity are indicated by their value (double angered would be KRAKEN_ANGERED: 2)
        // Items that can ignore lingering effects simply adjust the global value (by decrementing)
        $this->globals->set('KRAKEN_ANGERED', 0);
        $this->globals->set('SHARK_CHOMP_CHOMP', 0);
        $this->globals->set('SHARK_SUBMERGED', 0);
        $this->globals->set('SIRENS_TEMPTING_TUNE', 0);
        $this->globals->set('SIRENS_SCREECH', false);

        $this->populateDatabase();

        // Activate first player once everything has been initialized and ready.
        //$this->activeNextPlayer();

        // Return my first state, check for breaches
        return STATE_CHECK_FOR_BREACHES;
    }

    /**
     * Responsible for populating the Database to reflect initial game state. 
     * Called in setupNewGame.
     * See pages 6-7 of the rule book for details on game setup.
     */
    protected function populateDatabase()
    {
        // STEP B: Ship Assembly (chest setup)
        // Shuffle the chests and set two aside for each hull section
        $allChests = ["2pts", "4pts", "6pts", "1Reroll", "2Rerolls", "Upgrade", "Upgrade", "Upgrade", "ExtraCannon", "Empty"];
        $remainingChests = array_fill(0, 10, true);
        $selectedChests = [];
        while (count($selectedChests) < 6)
        {
            $rand = \bga_rand(0, 9);
            if ($remainingChests[$rand])
            {
                $remainingChests[$rand] = false;
                $selectedChests[] = $allChests[$rand];
            }
        }
        $tableRows = [];
        for ($level = -1; $level > -4; $level--)
        {
            for ($i = 0; $i < 2; $i++)
            {
                $tableRows[] = "('$level', '" . array_pop($selectedChests) . "')";
            }
        }
        $sqlData = implode(',', $tableRows);
        $this->DbQuery("INSERT INTO `chests` (`location`, `value`) VALUES $sqlData;");

        // Setup the water cards ~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~
        // Build the deck, make player hands, setup the water and treasure columns
        $waterDeckCards = [];

        // Randomly choose the apropriate number of clear water cards. (0 indexed, so 0-29)
        // (randomized to preserve the fun detail of unique text on each water card, indicated by type_arg)
        $clearWaterToRemoveCt = $this->tokens['waterDeck']['clearWater']['remove'][$this->getPlayersNumber()];
        $deckContainsCard = array_fill(0, 30, true);
        while ($clearWaterToRemoveCt > 0)
        {
            $rand = \bga_rand(0,29);
            if ($deckContainsCard[$rand])
            {
                $deckContainsCard[$rand] = false;
                $clearWaterToRemoveCt--;
            }
        }
        foreach ($deckContainsCard as $cardNo => $contains)
        {
            if ($contains)
                $waterDeckCards[] = ['type' => 'clearWater', 'type_arg' => $cardNo, 'nbr' => 1];
        }

        // Add gem and item cards
        $enemy = $this->globals->get('ENEMY');
        foreach ($this->tokens['waterDeck'] as $cardType => $details)
        {
            switch($details['type'])
            {
                case 'gem':
                    $waterDeckCards[] = ['type' => $cardType, 'type_arg' => 0, 'nbr' => $details['quantity']];
                    break;

                case 'item':
                case 'player item':
                    $waterDeckCards[] = ['type' => $cardType, 'type_arg' => 0, 'nbr' => 1];
                    break;  

                case 'enemy item':
                    if ($details['enemy'] === $enemy)
                        $waterDeckCards[] = ['type' => $cardType, 'type_arg' => 0, 'nbr' => $details['quantity']];
            }
        }

        $this->water->createCards($waterDeckCards, 'deck');

        // STEP G: Create players' hands
        // First we set aside all the clear water cards in their own temporary deck
        // Then we give each player their special item and 3 clear water cards.
        $this->water->moveCards(array_column($this->water->getCardsOfType('clearWater'), 'id'), 'clearWaterDeck');
        $this->water->shuffle('clearWaterDeck');
        foreach($this->loadPlayersBasicInfos() as $playerId => $details)
        {
            $itemInArray = $this->water->getCardsOfType($this->tokens['player_sheets'][$details['player_color']]['item']);
            $this->water->moveCard(array_pop($itemInArray)['id'], 'hand', $playerId);
            $this->water->pickCards(3, 'clearWaterDeck', $playerId);    
        }

        // STEP H: Draw water cards for the water and treasure columns
        // Because the clear waters were set aside in their own buffer deck and player hands are done, 
        // the regular deck only has gems, basic items, unused character items, and enemy items. 
        // Exactly what we need for the treasure column!
        // (and mark them as faceup for information control/obfuscation later)
        $this->water->shuffle('deck');
        $this->addToColumn('treasureColumn');
        $this->addToColumn('treasureColumn');
        $this->DbQuery("UPDATE `water` SET `card_face_up`=TRUE WHERE `card_location`='treasureColumn'");

        // STEP I, J: Assemble waterDeck and water column
        // Now we just need to add the clear waters back into the deck, shuffle, and put one in the water column.
        $this->water->moveAllCardsInLocation('clearWaterDeck', 'deck');
        $this->water->shuffle('deck');
        $this->addToColumn('waterColumn');

        // Now create the breaches deck ~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~
        // STEP K: Create the breaches deck and place one minor breah in the breaches column
        $breachDeckCards = [];
        $playerCounts = ['all', $this->getPlayersNumber()];

        // For each size breach ('minor', 'major', 'massive', 'monster'),
        foreach ($this->tokens['breaches'] as $breachSize => $details)
        {
            // For each appropriate player count value that exists,
            foreach ($playerCounts as $count)
            {
                if (!array_key_exists($count, $details['player counts']))
                    continue;
                // For each type_arg, create a breach card 
                foreach ($details['player counts'][$count] as $cardTypeArg)
                {
                    $breachDeckCards[] = ['type' => $breachSize, 'type_arg' => $cardTypeArg, 'nbr' => 1];
                }
            }
        }
        $this->breaches->createCards($breachDeckCards, 'deck');
        // Put one minor breach into the breachs column
        $minorBreaches = $this->breaches->getCardsOfType('minor');
        $this->addToColumn('breachesColumn', $this->breaches, (int) array_pop($minorBreaches)['id']);
        $this->breaches->shuffle('deck');

        // Assemble Cannons! ~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~
        // STEP N, O: Setup cannons, both busted and operational
        $cannons = [];
        for ($strength = 1; $strength <= 3; $strength++)
        {
            $cannons[] = ['type' => $strength, 'type_arg' => 0, 'nbr' => 3];    
        }   
        $this->cannons->createCards($cannons, 'deck');
        $singleShots = $this->cannons->getCardsOfType(1);
        $doubleShots = $this->cannons->getCardsOFType(2);
        $this->addToColumn('breachesColumn', null, (int) array_pop($singleShots)['id']);
        $this->addToColumn('breachesColumn', null, (int) array_pop($doubleShots)['id']);
        $this->addToColumn('cannonsColumn', null, (int) array_pop($singleShots)['id']);

        // Dice!!!! ~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~
        // All dice are initialized with a random value. 
        // This will have no actual effect on the game outcome, its just to match the look of a physical game where the dice would all begin with random values
        $sql = "INSERT INTO dice (`die_id`, `type`, `value`) VALUES ";
        $dice = array();
        
        // Assign the ids of the attack die to be greater than all the cannon ids
        $cannonInfo = $this->getCollectionFromDB("SELECT `card_id` FROM `cannon`");
        $cannonInfo = array_map('intval', array_keys($cannonInfo));
        $die_id = max($cannonInfo) + 1;

        // Create the special attack die
        for ($x = 0; $x < 2; $x++, $die_id++)
        {
            $value = \bga_rand(1, 6);
            $dice[] = "('$die_id', 'special', '$value')";
        }

        // Create the basic attack die (yes we still have the enemy from setting up the cards)
        for ($x = 0; $x < $this->tokens['enemyInfo'][$enemy]['basicDice']; $x++, $die_id++)
        {
            $value = \bga_rand(1, 6);
            $dice[] = "('$die_id', 'basic', '$value')";
        }

        // Create the cannon die: 3 of each type
        for ($strength = 1; $strength <= 3; $strength++)
        {
            $cannons = $this->cannons->getCardsOfType($strength);
            for ($x = 0; $x < 3; $x++)
            {
                $value = \bga_rand(1,6);
                $dice[] = "('" . array_pop($cannons)['id'] . "', '$strength', '$value')";
            }
        }

        $sql .= implode(',', $dice);
        $this->DbQuery($sql);
    }

    /**
     * This method is called each time it is the turn of a player who has quit the game (= "zombie" player).
     * You can do whatever you want in order to make sure the turn of this player ends appropriately
     * (ex: pass).
     *
     * Important: your zombie code will be called when the player leaves the game. This action is triggered
     * from the main site and propagated to the gameserver from a server, not from a browser.
     * As a consequence, there is no current player associated to this action. In your zombieTurn function,
     * you must _never_ use `getCurrentPlayerId()` or `getCurrentPlayerName()`, otherwise it will fail with a
     * "Not logged" error message.
     *
     * @param array{ type: string, name: string } $state
     * @param int $active_player
     * @return void
     * @throws feException if the zombie mode is not supported at this game state.
     */
    protected function zombieTurn(array $state, int $active_player): void
    {
        $state_name = $state["name"];
        $argFunction = 'arg' . ucfirst($state_name);
        $args = $this->$argFunction();

        // TODO Is it a problem actDeclareDial calls getCurrentPlayerId?? Probably need a default third param: playerId
        // Probably need that backdoor installed for all of these act.* functions for zombie compatibility
        if ($state["type"] === "activeplayer") 
        {
            switch ($state_name)
            {
                case 'declareDial':
                    $dialValue = $this->getRandomValue($args['possibleActions']);
                    $dialLocation = $dialValue;

                    // This allows the Zombie to "lie" with its dial, generally maintaining the spirit of the game with a little unpredactability
                    // 50% honest is the level Joseph suggested, thats what he is doing for his zombie players in his playtesting
                    $HONESTY_LEVEL = 50;
                    if (!$args['screech'] && \bga_rand(1, 100) > $HONESTY_LEVEL)
                        $dialLocation = $this->getRandomValue(array_diff($args['possibleActions'], [$dialValue]));
                    $this->actDeclareDial($dialValue, $dialLocation); 
                    break;
                    
                case 'resolveBucket':
                    $possibleIds = in_array('Draw', $args['possibleActions']) ? $args['possibleIdsDraw'] : $args['possibleIdsDiscard'];

                    if ($args['nbr'] > 1)
                    {
                        $ids = [];
                        while (count($ids) < $args['nbr'])
                            $ids[] = $this->getRandomValue(array_diff($possibleIds, $ids));
                        in_array('DrawMultiple', $args['possibleActions']) ? $this->actDrawMultiple($ids, $args['location']) : $this->actDiscardMultiple($ids, $args['location']);
                    }
                    else
                    {
                        $id = $this->getRandomValue($possibleIds);
                        in_array('Draw', $args['possibleActions']) ? $this->actDraw($id, $args['location']) : $this->actDiscard($id, $args['location']);
                    }
                    break;

                case 'resolvePlunder':
                    // Normal draw from the available treasures
                    if (in_array('Draw', $args['possibleActions']))
                        $this->actDraw($this->getRandomValue($args['possibleIdsDraw']), $args['location']);
                    // The Sirens' tempting tune
                    else
                    {
                        // To tempting tune or not? Random for now...
                        if ($this->getRandomBool())
                            $this->actTemptingTune();
                        else
                            $this->actPass();
                    }
                    break;

                case 'resolvePatch':
                    // Initial Draw or Discard
                    if (in_array('Draw', $args['possibleActions']))
                    {
                        if ($this->getRandomBool())
                            $this->actDraw($args['possibleIdsDraw'][0], $args['location']);
                        else
                            $this->actDiscard($this->getRandomValue($args['possibleIdsDiscard']));
                    }
                    // Deciding which thing to fix
                    else if (in_array('Patch', $args['possibleActions']))
                    {
                        // Fixing anything could be helpful
                        // Should the zombie go for chests? Then the zombie would need to decide on when to use them too
                        $patchTargets = [];
                        foreach ($args['possibleToPatch'] as $type => $details)
                        {
                            if (count($details) > 0)
                                $patchTargets[] = $type;
                        }
                        $type = $this->getRandomValue($patchTargets);
                        $id = $this->getRandomValue($args['possibleToPatch'][$type]);
                        $this->actPatch($id, $type);
                    }
                    // For now, zombie always contriubtes hammer if it can. Otherwise those big breaches will be near impossible to fix in big player counts...
                    else if (in_array('ContributeHammer', $args['possibleActions']))
                        $this->actContributeHammer(true);
                    break;

                case 'resolveFire':
                    // Initial fire action, must be done
                    if (in_array('Fire', $args['possibleActions']))
                        $this->actFire();
                    // Optional shoot ye treasure action if a cannon missed
                    else if (in_array('ShootYeTreasure', $args['possibleActions']))
                    {
                        if ($this->getRandomBool() && count($args['possibleDiscard']) > 0)
                        {
                            $treasure = $this->getRandomValue($args['possibleDiscard']);
                            $cannon = $this->getRandomValue($args['possibleToFireCannons']);
                            $this->actShootYeTreasuere($treasure, $cannon);
                        }
                        else
                            $this->actPass();
                    }
                    // Skullsair's special Draw action, choosing a treasure from the Skullsairs' Stash
                    else if (in_array('Draw', $args['possibleActions']))
                    {
                        if ($this->getRandomBool())
                        {
                            $nbr = \bga_rand(1, $args['nbr']);
                            $ids = [];
                            while (count($ids) < $nbr)
                                $ids[] = $this->getRandomValue(array_diff($args['possibleToDraw'], $ids));
                            $this->actDrawMultiple($ids, $args['location'], false);
                        }
                        else
                            $this->actPass();
                    }
                    break;
            }

            return;
        }

        // Make sure player is in a non-blocking status for role turn.
        if ($state["type"] === "multipleactiveplayer")
        {
            $this->gamestate->setPlayerNonMultiactive($active_player, '');
            return;
        }

        throw new \feException("Zombie mode not supported at this game state: \"{$state_name}\".");
    }       

    // Developer functions! TODO Probably remove or comment these in the final build
    public function giveCurrentPlayerCards($nbr)
    {
        $this->water->pickCardsForLocation($nbr, 'deck', 'hand', $this->getActivePlayerId());
    }

    public function testUpdate()
    {
        $this->notify->all('testUpdate', '', array(
            'playerNbr' => $this->getPlayersNumber(),
            'thresholdLevel' => $this->globals->get('THRESHOLD_LEVEL'),
        ));
    }

    #[Debug(reload: true)]
    public function debug_randomizeHands()
    {
        $this->water->moveAllCardsInLocation('hand', 'deck');
        $this->water->moveAllCardsInLocation('discard', 'deck');
        $this->water->shuffle('deck');
        
        foreach (array_keys($this->loadPlayersBasicInfos()) as $id)
            $this->water->pickCardsForLocation(\bga_rand(2,10), 'deck', 'hand', $id);
    }
    
    #[Debug(reload: true)]
    public function debug_randomizeChests()
    {
        // List all locations to go to
        $locations = array_keys($this->loadPlayersBasicInfos());
        $locations[] = '-10';
        $locations[] = '0';

        // Randomly select 6 values from locations
        $values = [];
        for ($i = 0; $i < 6; $i++)
            $values[] = $locations[\bga_rand(0, count($locations) - 1)];
        $ids = array_keys($this->getCollectionFromDB("SELECT `chest_id` FROM `chests`"));

        // Build up the UPDATE query
        $sqlString = '';
        for ($i = 0; $i < 6; $i++)
            $sqlString .= "WHEN {$ids[$i]} THEN {$values[$i]} ";
        $this->DbQuery("UPDATE `chests` SET `location` = CASE `chest_id` $sqlString END");
    }

    #[Debug(reload: true)]
    public function debug_gameEnd()
    {
        $this->pickCardsForWaterColumn(10);
        $this->globals->set('ENEMY_HP', 1);
        $this->globals->set('THRESHOLD_LEVEL', 4);
    }

    #[Debug(reload: true)]
    public function debug_getCard(string $cardName)
    {
        $player = $this->getCurrentPlayerId();
        $cardId = $this->DbQuery("SELECT `card_id` FROM `water` WHERE `card_type`='$cardName'");
        $card = $this->water->getCard($cardId);

        $this->water->moveCard($cardId, 'hand', $player);
        $this->notifyForCardsDrawn($player, array($card));
    }
    
    public function debug_rollEnemyDice()
    {
        $this->stRollEnemyDice();
    }

    public function debug_resolveEnemyDice()
    {
        $this->stResolveEnemyDice();
    }

    public function debug_resolveWater()
    {
        $this->resolveBasicWater();
    }

    public function debug_resolveBreach()
    {
        $this->resolveBasicBreach();
    }

    public function debug_resolveCannon()
    {
        $this->resolveBasicCannon();
    }

    // Helper Functions! ~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~
    public function getStateName()
    {
        return $this->gamestate->getCurrentMainState()['name'];
    }

    public function printStateName()
    {
        $state = $this->getStateName();
        $this->debug("Current game state: $state"); 
    }

    // Either true or false, 50/50 chance (used for zombie mode)
    private function getRandomBool()
    {
        return \bga_rand(0,1) == 1;
    }

    // Both getRandomKey and getRandomValue are straight out of the BGA docs
    private function getRandomKey(array $values): int|string|null
    {
        if ($values === []) {
            return null;
        }
        $keys = array_keys($values);
        return $keys[\bga_rand(0, count($keys) - 1)];
    }

    private function getRandomValue(array $values): mixed
    {
        $key = $this->getRandomKey($values);
        return $key === null ? null : $values[$key];
    }

    public function getNextPlayer(): int
    {
        $playerInfo = $this->getCollectionFromDB('SELECT `player_id`, `custom_order`, `dial_value` FROM `player` ORDER BY `custom_order`');
        $previousPlayer = $this->globals->get('PREVIOUS_PLAYER');
        $nextPlayer = '';
        
        // If previousPlayer is none, then the next player is the first player
        if ($previousPlayer === 'none')
            $nextPlayer = array_key_first($playerInfo);

        // If previousPlayer is the last person in turn order, then return -1 as a flag
        else if ($previousPlayer === array_key_last($playerInfo))
            $nextPlayer = -1;

        // Nontrivial general case: who is next??
        else
        {
            $targetOrder = (int) $playerInfo[$previousPlayer]['custom_order'];
            $nextPlayer = array_keys($playerInfo)[$targetOrder];
        }
        
        // Special case: previous player plundered (Does it need to wrap around for more plundering?)
        if ($previousPlayer !== 'none' && $playerInfo[$previousPlayer]['dial_value'] === 'plunder')
        {
            // If the next player is plundering, then it couldn't possibly wrap
            $nobodyPlundersNext = $nextPlayer <= 0 || $playerInfo[$nextPlayer]['dial_value'] !== 'plunder';

            // Dial values of each player in order (e.g. ['bucket', 'plunder', 'plunder', 'patch', 'fire'])
            $dialValues = array_column(array_values($playerInfo), 'dial_value'); 
            $plunderingPlayersNbr = array_count_values($dialValues)['plunder'];
            $theresStillEnoughTreasure = $this->water->countCardInLocation('treasureColumn') >= $plunderingPlayersNbr;
                
            if ($nobodyPlundersNext && $theresStillEnoughTreasure)
            {
                $nextPlayer = array_keys($playerInfo)[array_search('plunder', $dialValues)];
            }
        }

        return (int) $nextPlayer;
    }
    
    public function discard(int $cardId): array
    {
        if ($this->globals->get('KRAKEN_ANGERED') > 0)
        {
            $this->debug('KrakenAngered!');
            // The card does properly discard, but then it triggers basic die rolling and resolving
            $this->water->playCard($cardId);
            $dice = array_slice(array_keys($this->getCollectionFromDB("SELECT `die_id` FROM `dice` WHERE `type`='basic'")), 0, $this->globals->get('KRAKEN_ANGERED'));
            $sqlFilter = implode(',', $dice); 
            $diceRollMapping = []; $cases = ''; $attacks = [];
            while (count($dice) > 0)
            {
                $die = array_pop($dice);
                $roll = \bga_rand(1,6);
                $diceRollMapping[$die] = $roll;
                $cases .= "WHEN $die THEN $roll ";
                $attacks[$die] = $this->tokens['diceMappings']['basic'][$roll] ?? clienttranslate('Blank');
            }
            $this->DbQuery("UPDATE `dice` SET `value` = CASE `die_id` $cases END WHERE `die_id` IN ($sqlFilter)"); 
            $this->notify->all('rollEnemyDice', clienttranslate('Rolled ${rollResult}'), array(
                'rollResult' => implode(', ', array_values($attacks)),
                'diceRollMapping' => $diceRollMapping,
            ));

            // TODO somehow the player should have a way to ignore a result if they have the right item (stickyStarfish or decoyCannon)
            // It would prompt them here: after the dice rolled notif, but before it is resolved
            // Probably we need to break and give the player a chance to give input, and then resolve somehow after their input is given

            // Now actually resolve the rolls!
            foreach ($attacks as $id => $result)
            {
                if ($result !== 'Blank')
                {
                    $attack = "resolveBasic$result";
                    $this->$attack();
                }
            }
        }
        else if ($this->globals->get('SHARK_CHOMP_CHOMP') > 0)
        {
            $this->water->insertCardOnExtremePosition($cardId, 'sharksBelly', true);
            $this->notify->all('sharkChompChompMessage', clienttranslate('A card was discarded into the Shark\'s Belly.'), array());
        }
        else
            $this->water->playCard($cardId);

        return $this->water->getCard($cardId);
    }

    public function addToColumn(string $column, \Deck $component = null, $cardId = null): int
    {
        // Primary work
        if ($component == null)
            $component = ($column === 'waterColumn' || $column === 'treasureColumn') ? $this->water : $this->cannons;
        if ($cardId == null)
            $cardId = $component->getCardOnTop('deck')['id'];
        $component->insertCardOnExtremePosition($cardId, $column, COLUMN_BOTTOM);

        // Stats work
        if ($column === 'waterColumn')
            $this->bga->tableStats->inc('water_taken_on', 1);
        else if ($column === 'treasureColumn')
            $this->bga->tableStats->inc('plunder_revealed', 1);
        else if ($component == $this->breaches)
            $this->bga->tableStats->inc('breaches', 1);

        // Treasure column max length enforcement
        if ($column === 'treasureColumn' && $this->water->countCardInLocation('treasureColumn') > 5)
        {
            $discardId = (int) $this->water->getCardOnTop('treasureColumn')['id'];
            $discardedCard = $this->discard($discardId);
            $this->notifyForCardsDiscarded([$discardedCard], -1, 'discard', false);
        }
        return (int) $cardId;
    }

    public function setCardOrientation(int $cardId, bool $faceUp = false)
    {
        $faceUp = $faceUp ? 1 : 0;
        $this->DbQuery("UPDATE `water` SET `card_face_up`='$faceUp' WHERE `card_id`='$cardId'");
    }

    public function setCardsOrientation(array $cardIds, bool $faceUp = false)
    {
        $faceUp = $faceUp ? 1 : 0;
        $sqlData = implode(',', $cardIds);  
        $this->DbQuery("UPDATE `water` SET `card_face_up`='$faceUp' WHERE `card_id` IN ($sqlData)");
    }
    
    public function pickCardsForWaterColumn(int $number): array
    {
        $cardIds = [];
        while ($number-- > 0)
            $cardIds[] = $this->addToColumn('waterColumn');
        return $cardIds;
    }

    public function getRandomCardFrom(int $playerId)
    {
        $hand = $this->water->getPlayerHand($playerId);
        return array_keys($hand)[\bga_rand(0, count($hand) - 1)];
    }

    public function fireCannons(array $cannonIds, bool $reroll = false) : bool
    {
        // Roll each given cannon and update the database with the new values
        if ($cannonIds == null)
            throw new \BgaSystemException('Null cannonIds');
        else if (count($cannonIds) == 1)
            $this->DbQuery("UPDATE `dice` SET `value` = " . \bga_rand(1,6) . " WHERE `die_id` = '{$cannonIds[0]}'");
        else
        {
            $updateString = '';
            foreach ($cannonIds as $id) 
                $updateString .= "WHEN $id THEN " . \bga_rand(1,6) . ' ';
            $this->DbQuery("UPDATE `dice` SET `value` = CASE `die_id` $updateString END WHERE `die_id` IN ('". implode("','", $cannonIds)."')");
        }
   
        // Deal a damage to the enemy for each successful hit!
        $rolls = $this->getNonEmptyCollectionFromDB("SELECT `die_id`, `type`, `value` FROM `dice` WHERE `die_id` in ('" . implode("','", $cannonIds) . "')"); 
        $successes = 0;
        $diceChanged = array();

        foreach ($rolls as $id => $details) 
        {
            $cannon = ['single', 'double', 'triple'][((int) $details['type']) - 1];
            $this->bga->tableStats->inc("{$cannon}_cannon_rolls", 1);
            $this->bga->tableStats->inc("total_cannon_rolls", 1);
            $success = false;
   
            // A single shot cannon succeeds when the value is 1, 
            // A double shot cannon succeeds when the value is a 1 or 2, 
            // A triple shot cannon succeeds when the value is a 1, 2, or 3,
            // Except that Single shots always fail if the Shark is submerged.
            if ((int) $details['value'] <= (int) $details['type'])
            {
                $this->bga->tableStats->inc("{$cannon}_cannon_hits", 1);
                if ($this->globals->get('SHARK_SUBMERGED') > 0 && (int) $details['type'] === 1)
                    $this->notify->all('sharkSubmergedMessage', clienttranslate('A single shot cannon missed because the Shark is submerged!'), array());
                else
                {
                    $successes++;
                    $success = true;
                    $dieChanged = $this->damageEnemy();
                    if ($dieChanged != null)
                        $diceChanged[] = $dieChanged;
                }
            }

            // Add to LIST if it is a success or reroll
            if ($success || $reroll)
                $this->addToLIST($id);
        }

        $this->notify->all('firedCannons', clienttranslate('Fired ${totalNbr} cannons, ${hitNbr} enemy hits'), array(
            'totalNbr' => count($cannonIds),
            'rolls' => $rolls,
            'hitNbr' => $successes,
            'newHp' => $this->globals->get('ENEMY_HP'),
            'enemyDiceChanged' => $diceChanged,
        ));
        return $successes > 0;
    }
    
    public function damageEnemy()
    {
        $dieChanged = null;
        if ($this->globals->get('ENEMY_HP') > 0)
        {
            $hp = $this->globals->inc('ENEMY_HP', -1);
            $enemy = $this->globals->get('ENEMY');
            $enemyInfo = $this->tokens['enemyInfo'][$enemy];

            // Add/Remove a basic die if necessary
            if (array_key_exists($hp, $enemyInfo['adjustBasicDice']))
            {
                $dice = $this->getCollectionFromDB("SELECT `die_id`, `type`, `value` FROM `dice`");
                $dieIds = array_keys($dice);
                $dieIds = array_map('intval', $dieIds);
                $maxDieId = max($dieIds);
                $dieChanged = array('id' => $maxDieId, 'color' => 'Basic', 'face' => \bga_rand(1,6));

                switch ($enemyInfo['adjustBasicDice'][$hp])
                {
                    case 1:
                        $maxDieId++;
                        $dieChanged['id']++;
                        $this->DbQuery("INSERT INTO `dice` VALUES ('$maxDieId', 'basic', " . $dieChanged['face'] . ")");
                        break;

                    case -1:
                        $dieChanged['face'] = $dice[$maxDieId]['value'];
                        $this->DbQuery("DELETE FROM `dice` WHERE `die_id` = '$maxDieId'");
                        break;
                }
            }

            // Enemy reaction
            // If this enemy has triggers (meaning it has an effect that can be triggered by taking damage) and its triggers contains $hp, then the enemy reacts to damage!
            if (array_key_exists('triggers', $enemyInfo) && array_search($hp, $enemyInfo['triggers']) !== false)
            {
                $reaction = "the{$enemy}ReactsToDamage";
                $this->$reaction();
            }
        }
        return $dieChanged;
    }

    public function notifyForCardsDrawn(int $playerId, array $cards)
    {
        foreach ($cards as $card)
        {   
            // Obfuscated version for the other players
            $cardId = $card['id'];
            $cardDescription = $this->tokens['waterDeck'][$card['type']]['name'];
            $cardDescriptionObfuscated = $cardDescription;
            $cardObfuscated = $card;

            // If the card was face-down, obfuscate the details for the other players
            // If it was already facep-up (treasure column card or revealed clear water), then there is no need to obfuscate
            if (intval($this->getUniqueValueFromDB("SELECT `card_face_up` FROM `water` WHERE `card_id`='$cardId'")) == 0)
            {
                $cardObfuscated['type'] = 'backside';
                $cardObfuscated['type_arg'] = 0;
                $cardDescriptionObfuscated = clienttranslate('an unknown card');
            }

            $this->notify->all('actDraw', clienttranslate('${player_name} drew ${card_description}'), array(
                'player_id' => $playerId,
                'card_description' => $cardDescriptionObfuscated,
                'player_name' => $this->getPlayerNameById((int) $playerId),
                'card' => $cardObfuscated,  
            )); 
            $this->notify->player(intval($playerId), 'actDrawPrivate', clienttranslate('You drew ${card_description}'), array(
                'card_description' => $cardDescription,
                'card' => $card,
            ));
        }
    }

    // If $hidden, all sensitive info must be hidden from everyone else 
    public function notifyForCardsDiscarded(array $cards, int $playerId = -1, string $location = 'discard', bool $private = true)
    {
        if ($this->globals->get('SHARK_CHOMP_CHOMP') > 0)
            $location = 'sharksBelly';

        foreach ($cards as $card)
        {
            $cardDescription = $this->tokens['waterDeck'][$card['type']]['name'];

            if ($private)
            {
                // Make a private version for the other players
                $privateCard = $card;
                $privateCard['type'] = 'backside';
                $privateCard['type_arg'] = 0;

                $this->notify->all('actDiscard', clienttranslate('${player_name} discarded a card'), array(
                    'player_id' => $playerId,
                    'player_name' => $this->getPlayerNameById((int) $playerId),
                    'card' => $privateCard, 
                    'location' => $location,
                )); 
                $this->notify->player($playerId, 'actDiscardPrivate', clienttranslate('You discarded ${card_description}'), array(
                    'card_description' => $cardDescription,
                    'card' => $card,
                    'location' => $location,
                ));
            }
            else if ($playerId < 0)
                $this->notify->all('discard', clienttranslate('Discarded ${card_description}'), array(
                    'card_description' => $cardDescription,
                    'card' => $card,
                    'location' => $location,
                    'player_id' => $playerId,
                ));
            else
                $this->notify->all('discard', clienttranslate('${player_name} discarded a ${card_description}'), array(
                    'player_id' => $playerId,
                    'player_name' => $this->getPlayerNameById((int) $playerId),
                    'card_description' => $cardDescription,
                    'card' => $card,
                    'location' => $location,
                ));
        }
    }

    public function addToLIST($element)
    {
        $list = (array) $this->globals->get('LIST');
        $list[] = $element;
        $this->globals->set('LIST', $list);
    }

    public function removeFromLIST($element): bool
    {
        $list = (array) $this->globals->get('LIST');
        $key = array_search($element, $list);
        if ($key === false)
            return false;
        array_splice($list, $key, 1);
        $this->globals->set('LIST', $list);
        return true;
    }
    
//  public function obfuscateCard(int $id)
//  {
//      return ['id' => $id, 'type' => 'backside', 'type_arg' => 0];
//  }
//
//  public function obfuscateCards(array $ids)
//  {
//      $cards = [];
//      foreach ($ids as $id)
//          $cards[] = $this->obfuscateCard($id);
//      return $cards;
    //  }
    
    public function getEndScores(): array   
    {
        $endScores = array();
        foreach (array_keys($this->loadPlayersBasicInfos()) as $id)
        {
            $playerHand = array_column($this->water->getPlayerHand($id), 'type');
            $counts = array_count_values($playerHand);
            $endScores[$id] = ['handCount' => count($playerHand), 'pointCount' => 0];
            foreach ($playerHand as $cardName)
            {
                $value = $this->tokens['waterDeck'][$cardName]['value'];
                if (is_numeric($value))
                    $endScores[$id]['pointCount'] += $value;
                else if ($value === '*')
                {
                    switch ($cardName)
                    {
                        case 'waterFlask':
                            if (array_key_exists('clearWater', $counts))
                                $endScores[$id]['pointCount'] += $counts['clearWater'];
                            break;
                        case 'treasureMap':
                            if (!array_key_exists('clearWater', $counts))
                                $endScores[$id]['pointCount'] += 5;
                            break;

                        // We score the first cursed amulet for the whole collection and score all the other amulets at 0
                        case 'cursedAmulet':
                            $endScores[$id]['pointCount'] += [0 => 0, 1 => 1, 2 => 4, 3 => 4, 4 => 12, 5 => 12, 6 => 24][$counts['cursedAmulet']];
                            $counts['cursedAmulet'] = 0;
                            break;
                    }
                }
                else
                    throw new \BgaSystemException("stEndGameScoring: value of $cardName is <$value>, neither numeric nor '*'");

                if ($cardName === 'rubberDucky' && array_key_exists('clearWater', $counts))
                    $endScores[$id]['handCount'] -= $counts['clearWater'];
            }
        }

        // Account for points from chests
        foreach ($this->getObjectListFromDB("SELECT `chest_id`, `location`, `value` FROM `chests`") as $chest)
        {
            if (intval($chest['location']) > 0 && substr($chest['value'], 1) === 'pts')
                $endScores[$chest['location']]['pointCount'] += intval(substr($chest['value'], 0, 1));
        }

        return $endScores;
    }   

    public function initStats()
    {
// table
        // UNIVERSAL  
        $this->bga->tableStats->init("enemy", 0);
        $this->bga->tableStats->init("enemy_defeated", false);
        $this->bga->tableStats->init("rounds_number", 0);
        // THE BATTLE
        $this->bga->tableStats->init("water_taken_on", 1);
        $this->bga->tableStats->init("plunder_revealed", 2);
        $this->bga->tableStats->init("cannons_damaged", 2);
        $this->bga->tableStats->init("breaches", 1);
        // DICE INFO
        $this->bga->tableStats->init("special_blank_rolls", 0);
        $this->bga->tableStats->init("special_water_rolls", 0);
        $this->bga->tableStats->init("special_breach_rolls", 0);
        $this->bga->tableStats->init("special_1_rolls", 0);
        $this->bga->tableStats->init("special_2_rolls", 0);
        $this->bga->tableStats->init("special_rolls", 0);
        $this->bga->tableStats->init("basic_blank_rolls", 0);
        $this->bga->tableStats->init("basic_water_rolls", 0);
        $this->bga->tableStats->init("basic_breach_rolls", 0);
        $this->bga->tableStats->init("basic_cannon_rolls", 0);
        $this->bga->tableStats->init("basic_rolls", 0);
        $this->bga->tableStats->init("total_cannon_rolls", 0);
        $this->bga->tableStats->init("single_cannon_rolls", 0);
        $this->bga->tableStats->init("single_cannon_hits", 0);
        $this->bga->tableStats->init("double_cannon_rolls", 0);
        $this->bga->tableStats->init("double_cannon_hits", 0);
        $this->bga->tableStats->init("triple_cannon_rolls", 0);
        $this->bga->tableStats->init("triple_cannon_hits", 0);
        // THE EFFORT
        $this->bga->tableStats->init("water_bucketed", 0);
        $this->bga->tableStats->init("treasure_plundered", 0);
        $this->bga->tableStats->init("breaches_repaired", 0);
        $this->bga->tableStats->init("cannons_repaired", 0);
// player 
        // TURN BREAKDOWN
        $this->bga->playerStats->init("bucket_turns", 0);
        $this->bga->playerStats->init("plunder_turns", 0);
        $this->bga->playerStats->init("patch_turns", 0);
        $this->bga->playerStats->init("fire_turns", 0);
        // HAND MANAGEMENT
        $this->bga->playerStats->init("final_value_of_treasure", 0);
        $this->bga->playerStats->init("final_hand_size", 0);
        $this->bga->playerStats->init("cards_drawn", 0);
        $this->bga->playerStats->init("cards_discarded", 0);
        $this->bga->playerStats->init("items_used", 0);
        $this->bga->playerStats->init("shoot_ye_treasure", 0);
        // MISC
        $this->bga->playerStats->init("times_dial_value_and_column_differed", 0);
    }

    // (End of Helper functions)

    // Enemies! ~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~
    // Basic Enemy Dice:
    public function resolveBasicWater(): void
    {
        $this->debug("\nResolving basic water...\n");
        $this->notify->all('resolveBasicWater', clienttranslate('Resolved water die result: Dealt a card to water column'), array(
            'card' => ['id' => $this->addToColumn('waterColumn'), 'type' => 'backside', 'type_arg' => 0],
        ));
    }

    public function resolveBasicBreach(): void
    {
        if ($this->removeFromLIST('ignoreBreach'))
        {
            $this->notify->all('resolveBasicBreach', clienttranslate('Successfully ignored 1 breach die roll'), array());
            return;
        }
        $this->debug("\nResolving basic breach...\n");
        $id = $this->addToColumn('breachesColumn', $this->breaches);
        $card = $this->breaches->getCard($id);
        $this->notify->all('resolveBasicBreach', clienttranslate('Resolved breach die result: Dealt a ${type} to the Breaches Column'), array(
            'id' => $id,
            'card' => $card,
            'type' => $this->tokens['breaches'][$card['type']]['name'],
        ));
    }

    public function resolveBasicCannon(): void
    {
        $this->debug("\nResolving basic cannon...\n");
        if ($this->removeFromLIST('ignoreCannon'))
            $this->notify->all('resolveBasicCannonFailed', clienttranslate('Sucessfully ignored one cannon die roll'), array());    
        else if ($this->cannons->countCardsInLocation('cannonsColumn') == 0)
            $this->notify->all('resolveBasicCannonFailed', clienttranslate('Resolved basic cannon die result (no cannons in cannon column)'), array()); 
        else
        {
            $card = $this->cannons->getCardOnTop('cannonsColumn');
            $id = (int) $card['id'];
            $this->cannons->moveCard($id, 'breachesColumn');
            $this->notify->all('resolveBasicCannon', clienttranslate('Resolved basic cannon die result: a ${type} was damaged'), array(
                'type' => $this->tokens['cannons'][$this->cannons->getCard($id)['type']],
                'card' => $card,
                'dieValue' => $this->getUniqueValueFromDB("SELECT `value` FROM `dice` WHERE `die_id`='$id'"),
            ));
            $this->bga->tableStats->inc('cannons_damaged', 1);

        }
    }

    // Items!?!
    // All items with actual effects (not just points), in alphabetical order.
    // I'll slowly fill in the logic for each... sounds like fun!
    public function playCard($cardId)
    {

// OK SO SOMEWHERE IN THIS BLOCK IS THE SYNTAX ERROR, SOMETHING ABOUT A =

        $card = $this->water->getCard($cardId);
        $cardName = $card['type'];
        $sourcePlayer = $this->globals->get('PREVIOUS_PLAYER');
        $input = []; // WHAT IN THE WORLD IS THIS ANYWAYS?? This input that is missing is probably the problem...

        $message = ''; 
        if ($cardName == null || !array_key_exists($cardName, $this->tokens['waterDeck']))
            $message = "Item $cardName does not exist!";
        // TODO check that the needed player input are incliuded in $input (a player, a dial value, etc)

        if ($message !== '')
        {
            $this->dump('input', $input);
            throw new \BgaSystemException("playCard: item: $cardName, sourcePlayer: $sourcePlayer not allowed in state {$this->getStateName()}\n($message)");
        }
        $this->discard($cardId);

        // Heres a big switch statement for all the cards and their descriptions 
        switch ($cardName)
        {
            // Swap this card with 1 random card in another player's hand.
            // Very similar to boneClub
            case 'bottleORum':
                // If the target player has any cards, get a random one, and swap it with the bottleORum
//              if ($this->water->countCardInLocation('hand', $input['targetPlayer']) == 0)
//                  return false;
//              $newCard = $this->getRandomCardFrom($input['targetPlayer']);
//              $this->water->moveCard($newCard['id'], 'hand', $input['sourcePlayer']);
//              $this->water->moveCard($cardId, 'hand', $input['targetPlayer']);
//              // TODO notif???
                break;

            case 'captainsKey':
            // Take 1 Chest Token from the Breaches Column.
                break;

            // Change your Dial to a different action.
            case 'crackedCompass':
                break;

            // Ignore 1 cannon result.
            case 'decoyCannon':
                $this->addToLIST('ignoreCannon');
                break;

            // Peek at the top 5 cards of the Discard Pile. Reveal all Treasures and add them to your hand.
            case 'fishingNet':
                $topFive = $this->water->getCardsOnTop(5, 'discard');
                $treasures = array();
                foreach ($topFive as $cardId => $details)
                {
                    if ($details['type'] !== 'clearWater')
                        $treasures[$cardId] = $details;
                }
                
                if (count($treasures) > 0)
                {
                    $this->water->moveCards(array_keys($treasures), 'hand', $sourcePlayer);
                    $this->setCardsOrientation(array_keys($treasures), false);
                    $this->notifyForCardsDrawn($sourcePlayer, $treasures);
                }
                $this->notify->all('actPlayCard', clienttranslate('${player_name} drew ${nbr} cards with the Fishing Net'), array(
                    'player_name' => $this->getPlayerNameById($sourcePlayer),
                    'player_id' => $sourcePlayer,
                    'nbr' => count($treasures),
                ));
                // Private notif for the animations work? With specifics of which cards they saw
                break;

            // Peek at 1 random card in a player's hand. If it\'s a Treasure, swap it with a Treasure in your hand.
            case 'fishingRod':
                break;

            // Roll 1 Single-Shot die against the enemy for each cannon card in the Breaches Column.
            case 'flintPistol':
                // TODO there is a bug here that it is possible to have more than 3 cannons with ways to get an extra cannon...
                $nbr = intval($this->cannons->countCardInLocation('breachesColumn'));
                $singles = array_keys($this->getCollectionFromDB("SELECT `die_id` FROM `dice` WHERE `type`='1'"));
                $this->fireCannons(array_slice($singles, 0, $nbr));
                break;

            // Peek at the top 3 cards of the Water Deck. You may reveal 1 Gem and add it to your hand.
            case 'gemSifter':
                break;

            // Swap this card with a card in the Treasure Column.
            case 'grabbyCrabby':
                break;

            // Fix 1 Busted Cannon.
            case 'metalMallet':
                break;

            // Discard up to 3 face-up Clear Water cards from the Water Column.
            case 'moldyMop':
                break;

            // Clear water cards from your hand do not count toward your end-game hand size.
            case 'rubberDucky':
                break;

            // Give this card to another player. They must change their Dial to a different action.
            case 'silverDoubloon':
                break;

            // Discard 1 face-up Clear Water card in the Water Column or from your hand.
            case 'smellySponge':
                break;

            // "Just a dark reminder of your impending doom."
            case 'somberSkull':
                break;

            // Upgrade a Cannon card in the Cannon Column.
            case 'spareBarrel':
                break;

            // Ignore 1 Breach result.
            case 'stickyStarfish':
                $this->addToLIST('ignoreBreach');
                break;

            // Worth 5 Victory points if you have no Clear Water cards in your hand.
            case 'treasureMap':
                break;

            // Worth 1 Victory point for each Clear Water card in your hand.
            case 'waterFlask':
                break;

            // Give 1 Clear Water card in your hand to another player.
            case 'waterPistol':
                break;

            // Gain 1 extra Hammer this round.
            case 'woodenMallet':
                break;


            // Enemy Cards! ~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~
            // Kraken cards
            // Ignore 1 Splash result this round.
            case 'warDrum':
                $this->globals->set('FLAG', true);
                break;

            // Ignore 1 Angered result this round.
            case 'hurdyGurdy':
                $this->globals->inc('KRAKEN_ANGERED', -1);
                break;

            // Shark cards  
            // Move the top 3 cards from the Shark's Belly to the Discard.
            case 'fishyBait':
                $sharksBelly = $this->water->getCardsInLocation('sharksBelly', null, 'location_arg');   
                $topCards = array_slice($sharksBelly, 0, 3);
                foreach (array_keys($topCards) as $id)
                {
                    // Moves the card to the discard pile
                    $this->water->playCard($id);

                    // Obfuscates it so we dont reveal hidden info to the frontend and ensures the animation is handled correctly 
                    $topCards[$id]['type'] = 'backside';
                    $topCards[$id]['type_arg'] = 0;
                }

                $this->notify->all('actPlayCard', clienttranslate('${nbr} cards moved from the Shark\'s Belly to the Discard.'), array(
                    'cards' => $topCards,
                ));
                // TODO notif??
                break;

            // Ignore all Submerged results this round.
            case 'cheekyChum':
                $this->globals->inc('SHARK_SUBMERGED', -2);
                break;

            // Sirens' cards
            // Ignore all Screech results this round.
            case 'sirenSilencers':
                $this->globals->inc('SIREN_SCREECH', -2);
                break;
                
            // Before resolving dice, flip all Basic Attack dice to their opposite sides.
            case 'sirenShiner':
                $dice = $this->getCollectionFromDB("SELECT `die_id`, `value` FROM `dice` WHERE `type`='basic'", true);
                $updateString = '';
                foreach (array_keys($dice) as $id)
                {
                    $dice[$id] = 7 - intval($dice[$id]);
                    $updateString .= "WHEN $id THEN {$dice[$id]} ";
                }
                $ids = implode(',', $array_keys($dice));
                $this->DbQuery("UPDATE `dice` SET `value` = CASE `die_id` $updateString END WHERE `die_id` IN ($ids)");
                break;

            // Skullsairs   
            // Collect more for a combined value: 1=1VP, 2=4VP, 4=12VP, 6=24VP.
            case 'cursedAmulet':
                break;

            // Player cards! ~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~        
            // Move your Dial to the top of the Treasure Column.
            case 'cutlass':
                break;

            // Discard a Minor Breach from the Breaches Column.
            case 'trustyCarrot':
                break;

            // Steal 1 random card from a player who resolved a Treasure this round.
            // Heavily based on bottleORum
            case 'boneClub':
//              if ($this->water->countCardInLocation('hand', $input['targetPlayer']) == 0 || $this->DbQuery("SELECT `dial_value` FROM `player` WHERE `player_id`='{$input['targetPlayer']}'", true) != 'plunder')
//                  return false;
//              $newCard = $this->getRandomCardFrom($input['targetPlayer']);
//              $this->water->moveCard($newCard['id'], 'hand', $input['sourcePlayer']);
//              // TODO notif???
                break;

            // Reveal a card in the Water Column. If it's a Treasure, add it to your hand.
            case 'harpoon':
                break;

            // Roll 1 Triple-Shot die against the enemy. On a miss, deal a Breach card to the Breaches Column.
            case 'grenado':
                $triple = $this->getObjectFromDB("SELECT `die_id` from `dice` where `type`='3' LIMIT 1")['die_id'];
                if (!$this->fireCannons([$triple]))
                    $this->resolveBasicBreach();
                break;

            // Reveal a player's Dial. If they lied, draw 2 cards from the Water Deck. Otherwise, discard 2 cards.
            case 'spyGlass':
                break;
        }
    }


//  // Heres a big switch statement for all the cards and their descriptions 
//  switch ($cardName)
//  {
//      // Swap this card with 1 random card in another player's hand.
//      case 'bottleORum':
//          break;
//
//      case 'captainsKey':
//      // Take 1 Chest Token from the Breaches Column.
//          break;
//
//      // Change your Dial to a different action.
//      case 'crackedCompass':
//          break;
//
//      // Ignore 1 cannon result.
//      case 'decoyCannon':
//          break;
//
//      // Peek at the top 5 cards of the Discard Pile. Reveal all Treasures and add them to your hand.
//      case 'fishingNet':
//          break;
//
//      // Peek at 1 random card in a player's hand. If it\'s a Treasure, swap it with a Treasure in your hand.
//      case 'fishingRod':
//          break;
//
//      // Roll 1 Single-Shot die against the enemy for each cannon card in the Breaches Column.
//      case 'flintPistol':
//          break;
//
//      // Peek at the top 3 cards of the Water Deck. You may reveal 1 Gem and add it to your hand.
//      case 'gemSifter':
//          break;
//
//      // Swap this card with a card in the Treasure Column.
//      case 'grabbyCrabby':
//          break;
//
//      // Fix 1 Busted Cannon.
//      case 'metalMallet':
//          break;
//
//      // Discard up to 3 face-up Clear Water cards from the Water Column.
//      case 'moldyMop':
//          break;
//
//      // Clear water cards from your hand do not count toward your end-game hand size.
//      case 'rubberDucky':
//          break;
//
//      // Give this card to another player. They must change their Dial to a different action.
//      case 'silverDoubloon':
//          break;
//
//      // Discard 1 face-up Clear Water card in the Water Column or from your hand.
//      case 'smellySponge':
//          break;
//
//      // "Just a dark reminder of your impending doom."
//      case 'somberSkull':
//          break;
//
//      // Upgrade a Cannon card in the Cannon Column.
//      case 'spareBarrel':
//          break;
//
//      // Ignore 1 Breach result.
//      case 'stickyStarfish':
//          break;
//
//      // Worth 5 Victory points if you have no Clear Water cards in your hand.
//      case 'treasureMap':
//          break;
//
//      // Worth 1 Victory point for each Clear Water card in your hand.
//      case 'waterFlask':
//          break;
//
//      // Give 1 Clear Water card in your hand to another player.
//      case 'waterPistol':
//          break;
//
//      // Gain 1 extra Hammer this round.
//      case 'woodenMallet':
//          break;
//
//
//      // Enemy Cards! ~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~
//      // Kraken cards
//      // Ignore 1 Splash result this round.
//      case 'warDrum':
//          break;
//
//      // Ignore 1 Angered result this round.
//      case 'hurdyGurdy':
//          break;
//
//      // Shark cards  
//      // Move the top 3 cards from the Shark's Belly to the Discard.
//      case 'fishyBait':
//          break;
//
//      // Ignore all Submerged results this round.
//      case 'cheekyChum':
//          break;
//
//      // Sirens' cards
//      // Ignore all Screech results this round.
//      case 'sirenSilencers':
//          break;
//
//      // Before resolving dice, flip all Basic Attack dice to their opposite sides.
//      case 'sirenShiner':
//          break;
//
//      // Skullsairs   
//      // Collect more for a combined value: 1=1VP, 2=4VP, 4=12VP, 6=24VP.
//      case 'cursedAmulet':
//          break;
//
//
//      // Player cards! ~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~        
//      // Move your Dial to the top of the Treasure Column.
//      case 'cutlass':
//          break;
//
//      // Discard a Minor Breach from the Breaches Column.
//      case 'trustyCarrot':
//          break;
//
//      // Steal 1 random card from a player who resolved a Treasure this round.
//      case 'boneClub':
//          break;
//
//      // Reveal a card in the Water Column. If it's a Treasure, add it to your hand.
//      case 'harpoon':
//          break;
//
//      // Roll 1 Triple-Shot die against the enemy. On a miss, deal a Breach card to the Breaches Column.
//      case 'grenado':
//          break;
//
//      // Reveal a player's Dial. If they lied, draw 2 cards from the Water Deck. Otherwise, discard 2 cards.
//      case 'spyGlass':
//          break;
//  }

    // Special Enemy Dice: ~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~
    // The Kraken   
    // Splash: Place the top card in the Treasure Column face-down into the Water Column.
    public function resolveKrakenAttack1(): void
    {
        $this->debug("\nResolving Kraken's special attack #1!\n");
        $card = $this->water->getCardOnTop('treasureColumn');
        $this->addToColumn('waterColumn', null, $card['id']);
        $this->setCardOrientation((int) $card['id'], false);
        $this->notify->all('resolveKrakenSplash', clienttranslate('Resolved Splash die result: Moved ${card_description} from the top of the Treasure Column face-down into the Water Column'), array(
            'card_description' => $this->tokens['waterDeck'][$card['type']]['name'],
            'card' => $card,
        ));
    }
    
    // Angered: When a card is added to the discard pile this round, immediately roll and resolve 1 Basic Attack Die. (Place this die on the discard pile as a reminder.)
    public function resolveKrakenAttack2(): void
    {
        $this->debug("\nResolving Kraken's special attack #2!\n");
        $this->globals->inc('KRAKEN_ANGERED', 1);
        // TODO put something in the notif to indicate the multiplicity of the attack (are there one or two angered attacks this round?)
        // I'm thinking where it says "roll and resolve 1 Basic Attack Die", replace the 1 with multiplicity?
        $this->notify->all('resolveKrakenAngered', clienttranslate('Resolved Angered die result: ${explanation}'), array(
            'explanation' => $this->tokens['enemySheets']['Kraken']['specialAttack2']['effect'],
        ));
    }
    
    // The Shark!
    // Chomp, Chomp!: All cards discarded this round go to the Shark's Belly face-down
    public function resolveSharkAttack1(): void 
    {
        if ($this->globals->inc('SHARK_CHOMP_CHOMP', 1) == 1)
            $this->notify->all('resolveSharkChompChomp', clienttranslate('Resolved Chomp, Chomp! die result: ${explanation}'), array(
                'explanation' => $this->tokens['enemySheets']['Shark']['specialAttack1']['effect'],
            ));
    }

    // Submerged: When firing at the Shark this round, only Double-shot and Triple-Shot cannons can deal damage
    public function resolveSharkAttack2(): void 
    {
        if ($this->globals->inc('SHARK_SUBMERGED', 1) == 1)
            $this->notify->all('resolveSharkSubmerged', clienttranslate('Resolved Submerged die result: ${explanation}'), array(
                'explanation' => $this->tokens['enemySheets']['Shark']['specialAttack2']['effect'],
            ));
    }

    // When the shark receives damage and there is an *, the shark reacts to taking damage by moving all cards from the shark's belly to the water column
    public function theSharkReactsToDamage(): void 
    {
        $sharksBelly = $this->water->getCardsInLocation('sharksBelly', null, 'location_arg');   
        foreach ($sharksBelly as $card)
            $this->addToColumn('waterColumn', null, $card['id']);
        $this->notify->all('theSharkReactsToDamage', clienttranslate('${explanation} Moved ${nbr} cards to the Water Column.'), array(
            'explanation' => $this->tokens['enemySheets']['Shark']['reactToDamage'],
            'nbr' => count($sharksBelly),
            'cardIds' => array_column($sharksBelly, 'id'),
        ));
    }

    // The Sirens!
    // Tempting Tune: The last player to resolve a Plunder this round may also draw 2 cards from the Water Deck.
    public function resolveSirensAttack1(): void
    {
        $this->globals->inc('SIRENS_TEMPTING_TUNE', 2);
        $this->notify->all('resolveTemptingTune', clienttranslate('Resolved Tempting Tune die result: ${explanation}'), array(
            'explanation' => $this->tokens['enemySheets']['Sirens']['specialAttack1']['effect'],
        ));
    }

    // Screech! Players cannot talk until Dials are revealed. Players declare actions by placing their Dials in front of them instead of in columns. Once all Dials are revealed, place them in their matching columns in player order, starting with the First Mate.
    public function resolveSirensAttack2(): void
    {
        $this->globals->set('SIRENS_SCREECH', true);
        $this->notify->all('resolveScreech', clienttranslate('Resolved Screech! die result: ${explanation}'), array(
            'explanation' => $this->tokens['enemySheets']['Sirens']['specialAttack2']['effect'],
        ));
    }


    // The Skullsairs!  
    // Cursed Search: All players must reveal 1 Cursed Amulet in their hand if able. If they have one, they must reveal a card at random from their hand. If its a Treasure, add it to the Skullsairs' Stash.
    public function resolveSkullsairsAttack1(): void 
    {
        // Is it better to get a list of players with amulets, and then only load cards in their hands individually, or to get all players hands and then use that to determine who has the cursed amulets?
        // Basically is it better to let SQL do the bulk of the work or a simple for loop and call it done? Which is more efficient? Which is more understandable?

        // Im going to go with SQL. I think its plenty efficient and understandable, and it plays nicely with the getRandomCardFrom function
        
        $this->notify->all('resolveCursedSearchMessage', clienttranslate('Resolving Cursed Search'), array());
        $allPlayers = array_keys($this->loadPlayersBasicInfos());
        $playersWithAmulets = array_unique(array_values($this->getCollectionFromDB("SELECT `card_id`, `card_location_arg` FROM `water` WHERE `card_type`='cursedAmulet' AND `card_location`='hand'", true)));
        foreach (array_diff($allPlayers, $playersWithAmulets) as $playerId)
            $this->notify->all('resolveCursedSearchMessage', clienttranslate('${player_name} does not have a Cursed Amulet.'), array(
                'player_id' => $playerId,
                'player_name' => $this->getPlayerNameById((int) $playerId), 
            ));

        foreach ($playersWithAmulets as $playerId)
        {
            $card = $this->water->getCard($this->getRandomCardFrom(intval($playerId)));
            $this->notify->all('resolveCursedSearchMessage', clienttranslate('${player_name} has a Cursed Amulet! They reveal they have a ${card_description} in their hand!'), array(
                'player_id' => $playerId,
                'player_name' => $this->getPlayerNameById((int) $playerId), 
                'card_description' => $this->tokens['waterDeck'][$card['type']]['name'],
            ));

            if ($card['type'] !== 'clearWater')
            {
                $this->water->insertCardOnExtremePosition($card['id'], 'skullsairsStash', true);
                $this->notifyForCardsDiscarded([$card], intval($playerId), 'skullsairsStash', false);
            }
        }
    }

    // Boarding Party: Move the lowest card in the Treasure column to the Skullsairs' Stash.
    public function resolveSkullsairsAttack2(): void 
    {
        $treasureColumn = $this->water->getCardsInLocation('treasureColumn', null, 'location_arg');
        // Safety measure but probably not necessary 
        // (this function call should always immediately follow putting at least two treasure cards into the treasure column so this should never matter)
        if (count($treasureColumn) == 0)
            return;
        $card = $treasureColumn[0];
        $this->water->insertCardOnExtremePosition($card['id'], 'skullsairsStash', true);
        $this->notify->all('resolveBoardingParty', clienttranslate('Resolved Boarding Party die result: ${explanation}. Moved ${card_description} to the Skullsairs\' Stash.'), array(
            'explanation' => $this->tokens['enemySheets']['Skullsairs']['specialAttack2']['effect'],
            'card' => $card,
            'card_description' => $this->tokens['waterDeck'][$card['type']]['name'],
        ));
    }

    public function theSkullsairsReactsToDamage(): void 
    {
        $playerId = $this->getActivePlayerId();
        $nbr = $this->globals->inc('COUNTER', 1);
        // TODO Maybe it would make more sense to move this notif elsewhere? If the player deals multiple damage in one turn then this would display for each damage with different values of nbr...
        $this->notify->all('theSkullsairsReactsToDamageMessage', clienttranslate('${player_name} may choose ${nbr} card(s) from the Skullsairs\' Stash'), array(
            'player_id' => $playerId,
            'player_name' => $this->getPlayerNameById((int) $playerId),
            'nbr' => $nbr,
        ));
    }
}
