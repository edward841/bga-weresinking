/**
 *------
 * BGA framework: Gregory Isabelli & Emmanuel Colin & BoardGameArena
 * weresinking implementation : © Edward Niemann <edward.niemann841@gmail.com>
 *
 * This code has been produced on the BGA studio platform for use on http://boardgamearena.com.
 * See http://en.boardgamearena.com/#!doc/Studio for more information.
 * -----
 *
 * weresinking.js
 *
 * weresinking user interface script
 * 
 * In this file, you are describing the logic of your user interface, in Javascript language.
 *
 */

define([
    "dojo","dojo/_base/declare",
    "ebg/core/gamegui",
    "ebg/counter",
    "ebg/stock",
    getLibUrl('bga-animations', '1.x'),
    getLibUrl('bga-cards', '1.x'),
    getLibUrl('bga-dice', '1.x'),
],
function (dojo, declare, gamegui, counter, stock, BgaAnimations, BgaCards, BgaDice, BgaScoreSheet) {
    return declare("bgagame.weresinking", ebg.core.gamegui, {
        constructor: function(){
            console.log('weresinking constructor');
              
            // Here, you can init the global variables of your user interface
            this.cardWidth = 120;
            this.cardHeight = 168;
            this.diceWidth = 30;
            this.smallCardGap = 24 / 100. * this.cardHeight;
            this.bigCardGap = 38 / 100. * this.cardHeight;
            
            this.handSizeCounters = {};
            this.chestSizeCounters = {};

            // Initialize stock:
            this.playerHand = null;
            this.waterDeck = null;
            this.waterDiscard = null;
            this.waterColumn = null;
            this.treasureColumn = null;
            this.breachesDeck = null;
            this.breaches = null;
            this.operationalCannons = null;
            this.bustedCannons = null;
            this.specialLocation = null;
            this.tempCards = null;
            this.permanentBreaches = 0;
        
            // This is the backbone of the getCardUniqueId for easily displaying any given item card.
            // Dead simple but effective: a list of the items in the order they occur in the sprite image. Split on space and find index of item in question
            var itemsString = 'backside boneClub harpoon trustyCarrot cutlass grenado spyGlass ruby sapphire emerald topaz amethyst decoyCannon fishingNet spareBarrel somberSkull bottleORum waterFlask rubberDucky stickyStarfish woodenMallet metalMallet treasureMap silverDoubloon captainsKey gemSifter crackedCompass moldyMop fishingRod grabbyCrabby smellySponge flintPistol waterPistol warDrum hurdyGurdy cheekyChum fishyBait sirenSilencers sirenShiner cursedAmulet';
            this.items = itemsString.split(' ');    

            // Client side state info
            this.clientStateArgs = {};
        },
        
        /*
            setup:
            
            This method must set up the game user interface according to current game situation specified
            in parameters.
            
            The method is called each time the game interface is displayed to a player, ie:
            _ when the game starts
            _ when a player refreshes the game page (F5)
            
            "gamedatas" argument contains all datas retrieved by your "getAllDatas" PHP method.
        */
        
        setup: function( gamedatas )
        {
            var playerCount = Object.values(gamedatas.players).length;
            console.log( "Starting game setup" );
            console.log( `Enemy is ${gamedatas.globals.enemy}.`);
            console.log(gamedatas);

            document.getElementById('game_play_area').insertAdjacentHTML('beforeend', `
            <div id="gameCenter"> 
                <div id="thresholdSheet" class="sheet threshold_${playerCount}players_level${gamedatas.globals.threshold}"></div>
                <div id="gameCore"> 
                    <div id="gameboard">
                        <div id="ship" class="shipLevel${gamedatas.globals.threshold}"></div>
                    </div>
                    <div id="cardsOnBoardWrapper" class="flexRow">
                        <div id="waterDrawPile"></div>
                        <div id="waterDiscardPile">
                            <div id="discardDice" class="sendToFront"></div>
                        </div>
                        <div id="breachesDrawPile"></div>
                    </div>
                    <div id="columns" class="flexRow">
                        <div id="waterColumnWrapper">
                            <div id="waterColumn" class="column"></div>
                            <div id="waterColumnDials" class="dialColumn"></div>
                        </div>
                        <div id="treasureColumnWrapper">
                            <div id="treasureColumn" class="column"></div>
                            <div id="treasureColumnDials" class="dialColumn">
                                <div id="treasureColumnAttackDice" class="sendToFront"></div>
                            </div>
                        </div>
                        <div id="breachesColumnWrapper" class="column">
                            <div id="permanentBreaches"></div>
                            <div id="bustedCannonsWrapper">
                                <div id="bustedCannons"></div>
                                <div id="bustedDice" class="diceColumn"></div>
                            </div>
                            <div id="breaches"></div>
                            <div id="chests"></div>
                            <div id="breachesColumnDials" class="dialColumn"></div>
                        </div>
                        <div id="cannonsColumnWrapper" class="column">
                            <div id="cannonColumnAttackDice" class="sendToFront"></div>
                            <div id="operationalCannonsWrapper">
                                <div id="cannonsColumn"></div>
                                <div id="operationalDice" class="diceColumn"></div>
                            </div>
                            <div id="cannonsColumnDials" class="dialColumn"></div>
                        </div>
                    </div>
                </div>
                <div id="enemySheetWrapper">
                    <div id="enemySheet" class="sheet enemy${gamedatas.globals.enemy}Front">
                        <div id="damageTokenSpaces" class="enemy${gamedatas.globals.enemyHP}HP damageCounter${gamedatas.globals.enemy}"></div>
                    </div>
                    <div id="enemyDice" class="sendToFront"></div>
                </div>
            </div>
            <div id="tempWrapper"></div>
            <div id="sirensScreechDialsWrapper" class="whiteblock hide">
                <b id="sirensScreechDialsLabel">${_('Declared Dials')}</b>
                <div id="sirensScreechDials"></div>
            </div>
            <div id="myHandWrapper"></div>
            <div id="otherHands"></div>
            <div id="myCharacterWrapper"></div>
            <div id="myCrewWrapper" class="whiteblock">
                <b id="myCrewLabel">${_('My crew')}</b>
                <div id="myCrew" class="flexRow"></div>
            </div>
            `);

            // Everything that a player can see that a spectator shouldnt have access to
            if (!this.bga.players.isCurrentPlayerSpectator())
            {
                const myHandDiv = document.getElementById('myHandWrapper'); 
                dojo.addClass(myHandDiv, 'whiteblock');
                myHandDiv.innerHTML = `
                    <b id="myHandLabel">${_('My hand')}</b>
                    <div id="myHand"></div>
                    <div id="otherChestsDiv_${gamedatas.currentPlayer}" class="revealedChests"></div>`;

                const playerColor = gamedatas.players[gamedatas.currentPlayer].color;
                const myCharacterDiv = document.getElementById('myCharacterWrapper');
                dojo.addClass(myCharacterDiv, 'whiteblock');
                myCharacterDiv.innerHTML = `
                    <b id="myCharacterLabel">${_('My character')}</b>
                    <div id="myCharacterItemsWrapper" class="flexRow">
                        <div id="myCharacter" class="sheet characterSheet actionSide" data-color="${playerColor}"></div>
                        <div id="myChests"></div>
                    </div>`;
            }

            // Adds the special location if we are playing the shark or skullsairs
            // (Yes this feels slightly out of place, but it has to be before setupCards call because it attaches a bga-cards object to the div)
            if (gamedatas.globals.hasOwnProperty('specialLocation'))
                dojo.create('div', {'id': 'specialLocation', 'class': 'card ' + gamedatas.globals.enemy + ' front'}, 'enemySheetWrapper');

            // Essential Setup: Managers, cards, dice: ~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~ 
            // create the animation manager, and bind it to the `game.bgaAnimationsActive()` function
            this.animationManager = new BgaAnimations.Manager({
                animationsActive: () => this.bga.gameui.bgaAnimationsActive(),
            });

            // create the card managers 
            this.setupManagers();
            
            // Add permanent breaches (must be before card setup so the cards know about permanent breaches)
            this.permanentBreaches = gamedatas.globals.permanentBreaches;
            for (let i = 0; i < this.permanentBreaches; i++)
            {
                dojo.create("div", {class: "permanentBreach"}, "permanentBreaches");
            }

            // Create the stocks and populate them
            this.setupDice(gamedatas);
            this.setupCards(gamedatas);

            // Notificataions
            this.setupNotifications();

            // Additional UI modifications to fine tune the look further ~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~
            // Sirens Screech attack modifies UI slightly if we are currently declaring dials during a Screech attack!
            if (gamedatas.globals.hasOwnProperty('screech') && gamedatas.globals.screech && gamedatas.gamestate.id <= gamedatas.constants.STATE_DECLARE_DIAL)
                this.addScreechEffect();

            // Player Panels!
            for (var playerId in gamedatas.players)
            {
                // Hide the first mate for all players except for the first mate
                var player = gamedatas.players[playerId];
                var hideFirstMate = "";
                if (playerId !== gamedatas.globals.firstMate + '')
                    hideFirstMate = " hide";

                // Hide the dial icon if the player has already declared their dial
// For now, keep the code ready here but hide the dial icon
//              var hideDialIcon = "";
//              var i = 0;
//              for (; i < this.gamedatas.playerorder.length; i++)
//                  if (gamedatas.dials[i].id + '' === playerId + '')
//                      break;
//              if (gamedatas.dials[i]['dial_location'] !== 'player')
//                  hideDialIcon = " hide";
//              <div id="dialIcon_${playerId}" class="dialIcon${hideDialIcon}"></div>

                // The meat and potatoes of the player panels
                this.getPlayerPanelElement(playerId).innerHTML = `
                <div class="flexRow iconsWrapper">
                    <div class="icon characterIcon" data-color="${player.color}"></div>
                    <div class="flexRow">
                        <div class="icon handSizeIcon"></div>
                        <span id="handSize_${playerId}" class="iconText">0</span>
                    </div>
                    <div class="flexRow">
                        <div class="icon chestsSizeIcon"></div>
                        <span id="chestSize_${playerId}" class="iconText">0</span>
                    </div>
                    <div class="firstMateIcon${hideFirstMate}"></div>
                </div>
                `;
                
                // Counter for hand size
                this.handSizeCounters[playerId] = new counter();
                this.handSizeCounters[playerId].create('handSize_' + playerId);
                this.handSizeCounters[playerId].setValue(Number(gamedatas.players[playerId].handSize));
                
                // Counter for chest size
                this.chestSizeCounters[playerId] = new counter();
                this.chestSizeCounters[playerId].create('chestSize_' + playerId);
                this.chestSizeCounters[playerId].setValue(Number(gamedatas.players[playerId].chestSize));
            }

            // Add character sheets for my crew such that their order matches the player panel order
            // (this ensures the order of character sheets matches the order dials are declared in, and the order first mate is passed in)
            this.otherPlayersChests = new Map();
            for (var player_index in gamedatas.playerorder)
            {
                let player_id = gamedatas.playerorder[player_index];
                if (player_id === gamedatas.currentPlayer)
                    continue;

                var color = gamedatas.players[player_id].color;
                dojo.create("div", {class: "otherPlayersItems", id: 'otherPlayer_'+player_id}, 'myCrew');
                dojo.create("div", {class: "sheet characterSheet backstorySide", 'data-color': color}, 'otherPlayer_'+player_id);
                let otherChestsElement = dojo.create("div", {id: 'otherPlayerChests_'+player_id}, 'otherPlayer_'+player_id);
                
                let otherPlayerChestStock = new BgaCards.LineStock(this.chestManager, otherChestsElement, {direction: 'column'});
                for (var i = 0; i < gamedatas.chests.revealed.length; i++)
                {
                    let chest = gamedatas.chests.revealed[i];
                    if (chest.location === player_id + '')
                        otherPlayerChestStock.addCard(chest);
                }

                this.otherPlayersChests.set(player_id, otherPlayerChestStock);
            }

            // Display chests in one of these two places because im getting a race condition between them
            if (gamedatas.otherHands != null)
                this.displayFinalState(gamedatas.otherHands, gamedatas.allChests, gamedatas.globals.enemyHP == 0, true);
            else if (!this.bga.players.isCurrentPlayerSpectator())
            {
                this.chests.addCards(gamedatas.chests.breachesColumn);
                this.myChests.addCards(gamedatas.myChests).then(() => {
                    for (var i = 0; i < gamedatas.myChests.length; i++)
                    {
                        let chest = gamedatas.myChests[i];
                        let element = this.myChests.getCardElement(chest);
                        dojo.create('div', {'class': 'myChestVisibility', 'data-chest-hidden': chest.hidden}, element);
                    }
                });
            }
            
            // Place dials if necessary (handling the special case of the screech of course)
            for (let i = 0; i < gamedatas.dials.length; i++)
            {
                var parentElement = (gamedatas.globals.hasOwnProperty('screech') && gamedatas.globals.screech) ? 'sirensScreechDials' : '';
                var dial = gamedatas.dials[i];
                if (dial['dial_location'] !== 'player')
                {
                    if (gamedatas.gamestate.id > gamedatas.constants.STATE_DECLARE_DIAL)
                        parentElement = this.actionToColumn(dial['dial_value']) + 'Dials';
                    else if (parentElement === '')
                        parentElement = this.actionToColumn(dial['dial_location']) + 'Dials';
                }
                else if (dial['id'] === (gamedatas.currentPlayer + ''))
                    parentElement = 'myCharacterItemsWrapper';
                else
                    parentElement = 'otherPlayer_' + dial['id'];
                dojo.create("div", {id: `dial_${dial['id']}`, class: "dial", 'data-value': dial['dial_value'], 'data-color': gamedatas.players[dial['id']].color}, parentElement);
            }
            
            // Place the Duties Checklist next to the correct character sheet
            if (gamedatas.currentPlayer === gamedatas.globals.firstMate)
                dojo.create("div", {id: "dutiesChecklist", class: "dutiesChecklist"}, "myCharacterItemsWrapper");
            else
                dojo.create("div", {id: "dutiesChecklist", class: "dutiesChecklist"}, "otherPlayer_"+gamedatas.globals.firstMate);

            

//            if (gamedatas.endScores != null)
//            {
//              for (let playerId in gamedatas.endScores)
//                  this.bga.playerPanels.getScoreCounter(playerId).setValue(Number(gamedatas.endScores[playerId].pointCount));
//            }
            // Score sheet
//          this.scoreSheet = new BgaScoreSheet.ScoreSheet(
//              document.getElementById(`my-score-sheet`), // an empty div on your template to place the score sheet on
//              {
//                  animationsActive: () => this.bga.gameui.bgaAnimationsActive(), // so the animation doesn't trigger on replay fast mode
//                  playerNameWidth: 80,
//                  playerNameHeight: 30,
//                  entryLabelWidth: 120,
//                  entryLabelHeight: 20,
//                  classes: 'score-sheet-background',
//                  players: gamedatas.players,
//                  entries: [
//                      {
//                          property: 'pointCount',
//                          label: _('Treasure Cards Point Value'),
//                          labelClasses: 'entries-label',
//                      },
//                      {
//                          property: 'handCount',
//                          label: _('Hand Size'),
//                          labelClasses: 'entries-label',
//                      },
//                  ],
//                  scores: gamedatas.endScores, // to defined if the game state is 99, else null, so the score displays directly on reload when the game is ended. If unset, the score sheet will be hidden by default.
////                    onScoreDisplayed: (property, playerId, score) => { // if you want to do something when a score is revealed
////                        if (property === 'total') {
////                            this.bga.playerPanels.getScoreCounter[playerId].setValue(score);
////                        }
////                    },
//              });

            // Controls the amount of space for cards (the height of the gap between the board and the player hand)
            this.correctGapUnderBoard();
            
            console.log( "Ending game setup" );
        },
        
        setupManagers: function()
        {
            // I was trying to be fancier and repeat less but I guess I'll just do the boring long way and move on
                
            this.waterManager = new BgaCards.Manager({
                animationManager: this.animationManager,
                type: `weresinking-water-card`,
                getId: (card) => card.id,
                setupFrontDiv: (card, div) => {
                    // The 10s being the number of cards across the spritesheet is and 7 being the number of rows of sprites in the spritesheet
                    div.style.backgroundPositionX = `${(10 - (this.waterDeckIndexCard(card) % 10)) * this.cardWidth}px`;
                    div.style.backgroundPositionY = `${(7 - Math.floor(this.waterDeckIndexCard(card) / 10)) * this.cardHeight}px`;
                    this.addTooltipHtml(div.id, `tooltip of ${card.type}`);
                },
                setupBackDiv: (card, div) => {},
                isCardVisible: card => Boolean(card.type) && card.type !== 'backside',
                cardWidth: this.cardWidth,
                cardHeight: this.cardHeight,
                cardBorderRadius: '5px',
                cardClickEventFilter: 'all', 
            });

            this.cannonsManager = new BgaCards.Manager({
                animationManager: this.animationManager,
                type: `weresinking-cannon-card`,
                getId: (card) => card.id,
                setupFrontDiv: (card, div) => {
                    div.style.backgroundPositionX = `${(4 - card.type) * this.cardWidth}px`;
                    this.addTooltipHtml(div.id, `tooltip of ${card.type}`);
                },
                setupBackDiv: (card, div) => {
                    div.style.backgroundPositionX = `${(7 - card.type) * this.cardWidth}px`;
                    this.addTooltipHtml(div.id, `tooltip of ${card.type}`);
                },
                // Front side is operational, backside is busted
///* FLAG */        onCardClick: (card) => this.onCardClick('cannon', card),
                isCardVisible: (card) => card.location === 'cannonsColumn',
                cardWidth: this.cardWidth,
                cardHeight: this.cardHeight,
                cardBorderRadius: '5px',
                cardClickEventFilter: 'all', 
            });

            this.breachesManager = new BgaCards.Manager({
                animationManager: this.animationManager,
                type: `weresinking-breach-card`,
                getId: (card) => card.id,
                setupFrontDiv: (card, div) => {
                    div.style.backgroundPositionX = `${(9 - card.type_arg) * this.cardWidth}px`;
                    this.addTooltipHtml(div.id, `tooltip of ${card.type}`);
                },
                setupBackDiv: (card, div) => {},
///* FLAG */        onCardClick: (card) => this.onCardClick('breach', card),
                isCardVisible: (card) => card.location === 'breachesColumn',
                cardWidth: this.cardWidth,
                cardHeight: this.cardHeight,
                cardBorderRadius: '5px',
                cardClickEventFilter: 'all', 
            });

            this.chestManager = new BgaCards.Manager({
                animationManager: this.animationManager,
                type: `weresinking-chest`,
                getId: (chest) => chest.id,
                setupFrontDiv: (chest, div) => {
                    div.dataset.value = chest.value;
                },
                setupBackDiv: (chest, div) => {
                    div.dataset.value = chest.value;
                },
                isCardVisible: (chest) => chest.value !== 'Backside',
                cardWidth: 69,
                cardHeight: 33.666,
                cardBorderRadius: '5px',
                cardClickEventFilter: 'all', 
            });

            this.diceManager = new BgaDice.Manager({
                animationManager: this.animationManager,
                type: 'weresinking-die',
                size: this.diceWidth,
                borderRadius: 15,
                getId: (die) => die.id,
                setupDieDiv: (die, element) => {
                    element.dataset.color = die.color ?? "Basic";
                },
            });
        },

        setupCards: function(gamedatas)
        {
            this.gapBetweenCardsAndDials = 10;
            this.gapBetweenCannonsAndBreaches = (this.permanentBreaches > 0) ? 30 : 20;

            this.waterDeck = this.setupDeck('waterDrawPile', this.waterManager, gamedatas.deckCount.water);
///* FLAG */    this.waterDeck.onCardClick = (card) => {this.onCardClick('deck', card);};
            
            this.waterDiscard = new BgaCards.DiscardDeck(this.waterManager, document.getElementById('waterDiscardPile'), {});
            this.waterDiscard.addCards(gamedatas.discardDeck);

            this.waterColumn = this.setupColumnStock('waterColumn', null, this.waterManager);
            this.waterColumn.onCardCountChange = (cardCount) => {dojo.style('waterColumn', 'height', `${this.calculateStockHeight(cardCount, this.smallCardGap)}px`)};
            this.treasureColumn = this.setupColumnStock('treasureColumn', null, this.waterManager);
            this.treasureColumn.onCardCountChange = (cardCount) => {dojo.style('treasureColumn', 'height', `${this.calculateStockHeight(cardCount, this.smallCardGap)}px`)};
            
            //this.cannonsDeck = this.setupDeck('cannonDrawPile', this.cannonManager, 1);   
            this.bustedCannons = this.setupColumnStock('breachesColumn', 'bustedCannons', this.cannonsManager, this.bigCardGap);
            this.bustedCannons.setSort((a, b) => a.type - b.type);
            this.bustedCannons.onCardCountChange = (cardCount) => {
                dojo.style('bustedCannonsWrapper', 'height', `${this.calculateStockHeight(cardCount, this.bigCardGap)}px`);
                if (cardCount == 0)
                    dojo.style('bustedCannonsWrapper', 'display', `none`);
                else
                    dojo.style('bustedCannonsWrapper', 'display', `block`);
            };

            this.breachesDeck = this.setupDeck('breachesDrawPile', this.breachesManager, gamedatas.deckCount.breaches);
            this.breaches = this.setupColumnStock('breachesColumn', 'breaches', this.breachesManager, this.bigCardGap);
            this.breaches.onCardCountChange = (cardCount) => {
                dojo.style('breaches', 'height', `${this.calculateStockHeight(cardCount, this.bigCardGap)}px`);
                if (cardCount == 0)
                    dojo.style('breaches', 'display', `none`);
                else
                    dojo.style('breaches', 'display', `block`);
            };

            this.operationalCannons = this.setupColumnStock('cannonsColumn', null, this.cannonsManager, this.bigCardGap);
            this.operationalCannons.onSelectionChange = (selection, lastChange) => this.updatePageTitle();
            this.operationalCannons.onCardCountChange = (cardCount) => {dojo.style('operationalCannonsWrapper', 'height', `${this.calculateStockHeight(cardCount, this.bigCardGap)}px`)};

            // Display available chests in the Breaches Column
            this.chests = new BgaCards.LineStock(this.chestManager, document.getElementById('chests'), {
                center: true,
                direction: 'column',
                gap: '10px',
            });
            
            this.chests.onCardCountChange = (cardCount) => {
                if (cardCount == 0)
                    dojo.style('chests', 'display', `none`);
                else
                    dojo.style('chests', 'display', `flex`);
            };

            // Set it up so you cannot select a cannon and breach at the same time
            this.resetBreachesSelection();
            this.bustedCannons.onSelectionChange = (selection, lastChanged) => {
                if (selection.length > 0) 
                {
                    this.breaches.unselectAll();
                    this.chests.unselectAll();
                }
                this.updatePageTitle();
            };
            this.chests.onSelectionChange = (selection, lastChanged) => {
                if (selection.length > 0)
                {
                    this.bustedCannons.unselectAll();
                    this.breaches.unselectAll();
                }
                this.updatePageTitle();
            };

            if (gamedatas.globals.enemy === 'Shark')
            {
                this.specialLocation = new BgaCards.DiscardDeck(this.waterManager, document.getElementById('specialLocation'), {});
                for (i = 0; i < gamedatas.globals.specialLocation; i++)
                    this.specialLocation.addCard({'id': -i, 'type': 'backside', 'type_arg': 0});
            }
            else if (gamedatas.globals.enemy === 'Skullsairs')
            {
                this.specialLocation = new BgaCards.DiscardDeck(this.waterManager, document.getElementById('specialLocation'), {});
                gamedatas.globals.specialLocation.forEach((card) => {this.specialLocation.addCard(card)});
            }

            this.populateStock(this.waterColumn, gamedatas.waterColumn);
            this.populateStock(this.treasureColumn, gamedatas.treasureColumn);

            this.populateStock(this.bustedCannons, gamedatas.bustedCannons);
            this.populateStock(this.operationalCannons, gamedatas.operationalCannons);

            this.populateStock(this.breaches, gamedatas.breaches);

            // Current player is a player (not a spectator)
            if (!this.bga.players.isCurrentPlayerSpectator())
            {
                // Player Hand
                const playerHandStock = BgaCards.LineStock;
                this.playerHand = new playerHandStock(this.waterManager, document.getElementById('myHand'), {
                    autoPlace: card => card.location === 'hand' && card.location_arg === this.player_id,
                    //fanShaped: true,
                });
                this.populateStock(this.playerHand, gamedatas.hand);
    ///* FLAG */    this.playerHand.onCardClick = (card) => {this.onCardClick('myHand', card);};
                
                // Players Chests
                this.myChests = new BgaCards.LineStock(this.chestManager, document.getElementById('myChests'), {
                    center: true,
                    direction: 'column',
                    gap: '10px',
                });
                this.myChests.onCardClick = (chest) => {
                    if (this.clientStateArgs?.chest?.id == chest.id)
                    {
                        this.bga.states.restoreServerGameState();
                        delete this.clientStateArgs.chest;
                    }
                    else
                    {
                        this.clientStateArgs.chest = chest;
                        this.setClientState('client_chestSelected');
                    }
                };


               this.playerHand.onSelectionChange = (selection, lastChange) => this.updatePageTitle();
            }
        },
        
        setupColumnStock: function(column, divId = null, manager, gap = this.smallCardGap)
        {
            if (divId == null)
                divId = column;

            // Function for manually positioning cards
            const manualPositionStockUpdateDisplay = (element, cards, lastCard, stock) => {
                cards.forEach((card, index) => {
                    const cardDiv = stock.getCardElement(card);
                    cardDiv.style.top = `${index*gap}px`;
                });
            };

            const stock = new BgaCards.ManualPositionStock(manager, document.getElementById(divId), undefined, manualPositionStockUpdateDisplay);
            stock.setSelectionMode('none');

            // Event listener for user clicks
///* FLAG */    stock.onCardClick = (card) => {this.onCardClick(divId, card);};

            // Correct formatting when cards are removed (otherwise the tops of the cards will still be offset for the stock and the whitespace will be all wrong)
            stock.onCardRemoved = (card) => {
                var element = stock.getCardElement(card);
                if (element != null)
                    element.style.top = '0px';
            };

            return stock;
        },

        setupDeck: function(divId, manager, cardNbr)
        {
            const deck = new BgaCards.Deck(manager, document.getElementById(divId), {
                cardNumber: cardNbr,
            });

            return deck;
        },

        populateStock: function(stock, cards)
        {
            console.log('Populating column...');
            for (var i in cards) 
            {
                var card = cards[i];
                this.printCard(card);
                stock.addCard(card);
            }
        },

        setupDice: function(gamedatas)
        {
            const diePerspective = 0;
            this.enemyDice = new BgaDice.LineStock(this.diceManager, document.getElementById('enemyDice'), {
                gap: '4px',
                perspective: diePerspective,
            }); 
            this.bustedDice = new BgaDice.LineStock(this.diceManager, document.getElementById('bustedDice'), {
                direction: "column",
                gap: (this.bigCardGap - this.diceWidth)+'px',
                perspective: diePerspective,
                sort: (a, b) => parseInt(a.color.slice(-1)) - parseInt(b.color.slice(-1)),
            });
            this.operationalDice = new BgaDice.LineStock(this.diceManager, document.getElementById('operationalDice'), {
                direction: "column",
                gap: (this.bigCardGap - this.diceWidth)+'px',
                perspective: diePerspective,
            });
            
            this.enemyDice.addDice(gamedatas.attackDice);
            this.bustedDice.addDice(gamedatas.bustedDice);
            this.operationalDice.addDice(gamedatas.operationalDice);
            
            switch (gamedatas.globals.enemy)
            {
                case 'Kraken':
                    this.discardDice = new BgaDice.LineStock(this.diceManager, document.getElementById('discardDice'), {
                        gap: '4px',
                        perspective: diePerspective,
                    });
                    gamedatas.attackDice.forEach((die) => {
                        if (die.color == 'Kraken' && die.face == 5)
                            this.discardDice.addDie(die, {fromStock: this.attackDice});
                    });
                    break;

                case 'Shark':
                    this.discardDice = new BgaDice.LineStock(this.diceManager, document.getElementById('discardDice'), {
                        gap: '4px',
                        perspective: diePerspective,
                    });
                    this.cannonColumnAttackDice = new BgaDice.LineStock(this.diceManager, document.getElementById('cannonColumnAttackDice'), {
                        gap: '4px',
                        perspective: diePerspective,
                    });
                    gamedatas.attackDice.forEach((die) => {
                        if (die.color == 'Shark' && die.face == 2)
                            this.discardDice.addDie(die, {fromStock: this.attackDice});
                        else if (die.color == 'Shark' && die.face == 5)
                            this.cannonColumnAttackDice.addDie(die, {fromStock: this.attackDice});
                    });
                    break;

                case 'Sirens':
                    this.treasureColumnAttackDice = new BgaDice.LineStock(this.diceManager, document.getElementById('treasureColumnAttackDice'), {
                        gap: '4px',
                        perspective: diePerspective,
                    });
                    gamedatas.attackDice.forEach((die) => {
                        if (die.color == 'Sirens' && die.face == 2)
                            this.treasureColumnAttackDice.addDie(die, {fromStock: this.attackDice});
                    });
                    break;

            }
        },

        ///////////////////////////////////////////////////
        //// Game & client states
        
        // onEnteringState: this method is called each time we are entering into a new game state.
        //                You can use this method to perform some user interface changes at this moment.
        //
        onEnteringState: function(stateName, args)
        {
            // Spectators shouldnt need any of these things
            if (this.bga.players.isCurrentPlayerSpectator())
                return;

            if (this.isCurrentPlayerActive())
            {
                switch(stateName)
                {
                    case 'resolveBucket':
                        if (args.args.possibleActions.includes('Draw'))
                        {
                            if (args.args.nbr == 1)
                            {
                                this.waterColumn.setSelectionMode('single');
                                this.waterColumn.onSelectionChange = (selection, lastChange) => {this.updatePageTitle()};
                            }
                            else
                            {
                                this.waterColumn.setSelectionMode('multiple');
                                this.waterColumn.onSelectionChange = (selection, lastChange) => {
                                    selection.length == args.args.nbr ? this.waterColumn.setSelectableCards(selection) : this.waterColumn.setSelectableCards();
                                    this.updatePageTitle();
                                };
                            }
                        }
                        break;

                    case 'resolvePlunder': 
                        if (args.args.possibleActions.includes('Draw'))
                        {
                            this.treasureColumn.setSelectionMode('single');
                            this.treasureColumn.onSelectionChange = (selection, lastChange) => {this.updatePageTitle()};
                        }
                        break;
                        
                    case 'resolvePatch':
                        if (args.args.possibleActions.includes('Patch'))
                        {
                            this.bustedCannons.setSelectionMode('single', args.args.possibleToPatch.cannon);    
                            this.breaches.setSelectionMode('single', args.args.possibleToPatch.breach);
                            this.chests.setSelectionMode('single', args.args.possibleToPatch.chest);
                        }
                        else if (args.args.possibleActions.includes('ContributeHammer'))
                        {
                            // Select the breach in question, forcefully disable deselecting the card, and mark everything else as not selectable
                            this.breaches.setSelectionMode('single', [args.args.card]); 
                            this.breaches.selectCard(args.args.card);
                            this.breaches.onSelectionChange = (selection, lastChange) => {if (selection.length == 0) this.breaches.selectCard(args.args.card)};
                            this.bustedCannons.setSelectionMode('single', []);
                        }
                        break;

                    case 'resolveFire':
                        if (args.args.possibleActions.includes('ShootYeTreasure'))
                        {
                            this.playerHand.setSelectionMode('single', args.args.possibleDiscard);
                            this.operationalCannons.setSelectionMode('single', args.args.possibleToFireCannons);
                            this.playerHand.onSelectionChange = (selection, change) => {this.updatePageTitle()};
                        }
                        else if (args.args.possibleActions.includes('DrawMultiple'))
                        {
                            //dojo.addClass('specialLocation', 'hide');
                            const skullsairsStashElement = dojo.create('div', {'id': 'skullsairsStashWrapper', 'class': 'whiteblock'}, 'tempWrapper');
                            skullsairsStashElement.innerHTML = `    
                                    <b id="skullsairsStashLabel">${_('Skullsairs Stash')}</b>
                                    <div id="skullsairsStash"></div>`
                            this.tempCards = new BgaCards.LineStock(this.waterManager, document.getElementById('skullsairsStash'), {});
                            this.tempCards.setSelectionMode('multiple');
                            args.args.possibleToDraw.forEach((card) => this.tempCards.addCard(card));
                            this.tempCards.onSelectionChange = (selection, lastChange) => {
                                if (selection.length >= args.args.nbr)
                                    this.tempCards.setSelectableCards(selection);
                                else
                                    this.tempCards.setSelectableCards();
                                this.updatePageTitle();
                            };
                        }
                        break;
                }

                // Possible Action based instead of state based
                if (args.args.possibleActions.includes('Draw') && args.args.location == 'deck')
                {
                    this.waterDeck.setSelectionMode('single');
                    this.waterDeck.selectAll();
                    this.waterDeck.onSelectionChange = (selection, lastChange) => {
                        if (selection.length == 0) 
                            this.waterDeck.selectAll()
                    };
                    this.updatePageTitle();
                }
                if (args.args.possibleActions.includes('Discard'))
                {
                    if (args.args.nbr > 1)
                    {
                        this.playerHand.setSelectionMode('multiple');
                        this.playerHand.onSelectionChange = (selection, lastChange) => {
                            selection.length == args.args.nbr ? this.playerHand.setSelectableCards(selection) : this.playerHand.setSelectableCards();
                            this.updatePageTitle();
                        };
                    }
                    else
                    {
                        this.playerHand.setSelectionMode('single');
                        this.playerHand.onSelectionChange = (selection, lastChange) => {this.updatePageTitle()};
                    }
                }
            }
            
            // Cannons have to be a totally seperate clause because could be triggered whether the player is active player or not
            switch (stateName)
            {
                case 'client_chestSelected':
                    this.myChests.setSelectionMode('single', [this.clientStateArgs.chest]);
                    this.myChests.selectCard(this.clientStateArgs.chest);
                    break;

                case 'client_upgradeCannon':
                    // Make selecting a card in one stock deselect everything in the other
                    this.bustedCannons.setSelectionMode('single');
                    this.bustedCannons.onSelectionChange = (selection, lastChange) => {
                        if (selection.length > 0)
                            this.operationalCannons.unselectAll();
                        this.updatePageTitle()
                    };

                    this.operationalCannons.setSelectionMode('single');
                    this.operationalCannons.onSelectionChange = (selection, lastChange) => {
                        if (selection.length > 0)
                            this.bustedCannons.unselectAll();
                        this.updatePageTitle()
                    };
                    break;

                case 'client_rerollCannon':
                    this.operationalCannons.setSelectionMode('multiple', args.args.possibleToFireCannons);
                    this.operationalCannons.onSelectionChange = (selection, lastChange) => {
                        if (selection.length == this.clientStateArgs.counter)
                            this.operationalCannons.setSelectableCards(selection);
                        else
                            this.operationalCannons.setSelectableCards(args.args.possibleToFireCannons);
                        this.updatePageTitle();
                    };
                    break;
            }
        },

        // onLeavingState: this method is called each time we are leaving a game state.
        //               You can use this method to perform some user interface changes at this moment.
        //
        onLeavingState: function( stateName )
        {
            // Spectators shouldnt need any of this
            if (this.bga.players.isCurrentPlayerSpectator())
                return;

            console.log( 'Leaving state: '+stateName );
            
            switch(stateName)
            {
                case 'resolveBucket': 
                    this.waterColumn.setSelectionMode('none');
                    this.playerHand.setSelectionMode('none');
                    break;
                case 'resolvePlunder':
                    this.treasureColumn.setSelectionMode('none');
                    break;
                case 'resolvePatch': 
                    this.resetBreachesSelection();
                    this.bustedCannons.setSelectionMode('none');
                    this.breaches.setSelectionMode('none');
                    this.chests.setSelectionMode('none');
                    this.playerHand.setSelectionMode('none');
                    this.waterDeck.setSelectionMode('none');
                    break;
                case 'resolveFire':
                    this.playerHand.setSelectionMode('none');
                    this.operationalCannons.setSelectionMode('none');   
                    if (this.tempCards != null)
                    { 
                        //dojo.removeClass('specialLocation', 'hide');
                        this.tempCards.getCards().forEach((card) => this.specialLocation.addCard(card));
                        this.tempCards = null;
                        dojo.empty('tempWrapper');
                    }
                    break;

                case 'client_chestSelected':
                    this.myChests.setSelectionMode('none');
                    break;

                case 'client_upgradeCannon':
                    this.operationalCannons.setSelectionMode('none');
                    this.bustedCannons.setSelectionMode('none');
                    break;

                case 'client_rerollCannon':
                    this.operationalCannons.unselectAll();
                    this.operationalCannons.setSelectionMode('none');
                    break;
            }               
        }, 

        // onUpdateActionButtons: in this method you can manage "action buttons" that are displayed in the
        //                      action status bar (ie: the HTML links in the status bar).
        //      
        onUpdateActionButtons: function( stateName, args )
        {
            // Spectators shouldnt need any of this
            if (this.bga.players.isCurrentPlayerSpectator())
                return;

            console.log( 'onUpdateActionButtons: '+stateName, args );
                      
            if( this.isCurrentPlayerActive() )
            {           
                switch( stateName )
                {
//               case 'playerTurn': 
//                  const playableCardsIds = args.playableCardsIds; // returned by the argPlayerTurn
//
//                  // Add test action buttons in the action status bar, simulating a card click:
//                  playableCardsIds.forEach(
/* FLAG *///                        cardId => this.statusBar.addActionButton(_('Play card with id ${card_id}').replace('${card_id}', cardId), () => this.onCardClick(cardId))
//                  ); 
//
//                    this.statusBar.addActionButton(_('Pass'), () => this.bga.actions.performAction("actPass"), { color: 'secondary' }); 
//                    break;
                    case 'declareDial':
                        this.statusBar.addActionButton(_('Bucket'), () => {this.onActualDialValueSelected(args.screech, 'bucket')});
                        this.statusBar.addActionButton(_('Plunder'), () => {this.onActualDialValueSelected(args.screech, 'plunder')});
                        if (args.possibleActions.includes('patch'))
                            this.statusBar.addActionButton(_('Patch'), () => {this.onActualDialValueSelected(args.screech, 'patch')});
                        if (args.possibleActions.includes('fire'))
                            this.statusBar.addActionButton(_('Fire'), () => {this.onActualDialValueSelected(args.screech, 'fire')});
                        break;

                    case 'client_selectDialLocation':
                        this.statusBar.addActionButton(_('Bucket'), () => this.bga.actions.performAction("actDeclareDial", {value: this.clientStateArgs.actualValue, location: 'bucket'}));
                        this.statusBar.addActionButton(_('Plunder'), () => this.bga.actions.performAction("actDeclareDial", {value: this.clientStateArgs.actualValue, location: 'plunder'}));
                        if (args.possibleActions.includes('patch'))
                            this.statusBar.addActionButton(_('Patch'), () => this.bga.actions.performAction("actDeclareDial", {value: this.clientStateArgs.actualValue, location: 'patch'}));
                        if (args.possibleActions.includes('fire'))
                            this.statusBar.addActionButton(_('Fire'), () => this.bga.actions.performAction("actDeclareDial", {value: this.clientStateArgs.actualValue, location: 'fire'}));
                        this.statusBar.addActionButton(_('Cancel'), () => {
                            this.clientStateArgs = {};
                            this.bga.states.restoreServerGameState();
                        }, {color: 'secondary'});
                        break;

                    case 'resolveBucket': 
                        if (args.possibleActions.includes('DrawMultiple'))
                            this.statusBar.addActionButton(_('Draw'), () => {this.bga.actions.performAction('actDrawMultiple', {'cardIds': this.waterColumn.getSelection().map(card => card.id), 'location': 'waterColumn'})}, {color: 'primary', disabled: this.waterColumn.getSelection().length != args.nbr});
                        else if (args.possibleActions.includes('Draw'))
                            this.statusBar.addActionButton(_('Draw'), () => {this.bga.actions.performAction('actDraw', {cardId: this.waterColumn.getSelection()[0].id, location: 'waterColumn'})}, {color: 'primary', disabled: this.waterColumn.getSelection().length == 0});
                        break;
                    case 'resolvePlunder':
                        if (args.possibleActions.includes('Draw'))
                            this.statusBar.addActionButton(_('Draw'), () => {this.bga.actions.performAction('actDraw',{cardId: this.treasureColumn.getSelection()[0].id, location: 'treasureColumn'})}, {color: 'primary', disabled: this.treasureColumn.getSelection().length == 0});
                        if (args.possibleActions.includes('Pass'))
                            this.statusBar.addActionButton(_('Pass'), () => {this.bga.actions.performAction('actPass');}, {color: 'secondary'});
                        if (args.possibleActions.includes('TemptingTune'))
                            this.statusBar.addActionButton(_('Tempting Tune: Draw 1 card from Water Deck'), () => {this.bga.actions.performAction('actTemptingTune');}, {color: 'primary'});
                        break;

                    case 'resolvePatch':
                        if (args.possibleActions.includes('Draw') && args.location == 'deck')
                            this.statusBar.addActionButton(_('Draw'), () => {
                                this.waterDeck.setSelectionMode('none');
                                this.bga.actions.performAction('actDraw', {cardId: 0, location: 'deck'});
                            }, {color: 'primary', disabled: this.waterDeck.getSelection().length == 0});
                        if (args.possibleActions.includes('Patch'))
                            this.statusBar.addActionButton(_('Patch'), () => {
                                card = this.bustedCannons.getSelection().concat(this.breaches.getSelection()).concat(this.chests.getSelection())[0];
                                this.bga.actions.performAction("actPatch", {
                                    'cardId': card.id,
                                    'type': card.type ?? 'chest',
                                });
                                this.bustedCannons.unselectAll();
                                this.breaches.unselectAll();
                                this.chests.unselectAll();
                            }, {color: 'primary', disabled: this.bustedCannons.getSelection().length + this.breaches.getSelection().length + this.chests.getSelection().length == 0});
                        else if (args.possibleActions.includes('ContributeHammer'))
                        {
                            this.statusBar.addActionButton(_('Yes'), () => {
                                this.bga.actions.performAction('actContributeHammer', {'contribute': true});
                            }, {color: 'primary'});
                            this.statusBar.addActionButton(_('No'), () => {
                                this.bga.actions.performAction('actContributeHammer', {'contribute': false});
                            }, {color: 'secondary'});
                        }
                        break;

                    case 'resolveFire':
                        const possibleActions = args.possibleActions;
                        if (possibleActions.includes("Fire"))
                            this.statusBar.addActionButton(_('Fire'), () => this.bga.actions.performAction("actFire"), { color: 'primary'});
                        if (possibleActions.includes("ShootYeTreasure"))
                        {
                            this.statusBar.addActionButton(_('Shoot Ye Treasure'), () => {
                                this.bga.actions.performAction("actShootYeTreasure", {
                                    'cardId': this.playerHand.getSelection()[0].id,
                                    'cannonId': this.operationalCannons.getSelection()[0].id,
                                    });
                                this.operationalCannons.unselectAll();
                                this.playerHand.unselectAll();
                            }, {color: 'primary', disabled: this.operationalCannons.getSelection().length != 1 || this.playerHand.getSelection().length != 1}); 
                        }
                        if (possibleActions.includes("Pass"))
                            this.statusBar.addActionButton(_('Pass'), () => this.bga.actions.performAction("actPass"), { color: 'secondary' }); 
                        if (possibleActions.includes("Draw") && this.tempCards != null)
                            this.statusBar.addActionButton(_('Draw Card(s)'), () => 
                                    this.bga.actions.performAction('actDrawMultiple', {'cardIds': this.tempCards.getSelection().map(card => card.id), 'location': 'skullsairsStash', 'exactly': false})
                                , {color: 'primary', disabled: this.tempCards.getSelection().length == 0});
                        break;

//                  case 'resolveBucket':
//                      const currentAction = args.possibleActions[0];
//                      this.statusBar.addActionButton(_(currentAction), () => this.bga.actions.performAction("act" + currentAction, {cardId: }));
                }

                if (args.possibleActions.includes('DiscardMultiple'))
                    this.statusBar.addActionButton(_('Discard'), () => {
                        this.bga.actions.performAction('actDiscardMultiple', {'cardIds': this.playerHand.getSelection().map(card => card.id)});
                        this.playerHand.setSelectionMode('none');
                    }, {color: 'primary', disabled: this.playerHand.getSelection().length != args.nbr});
                else if (args.possibleActions.includes('Discard'))
                    this.statusBar.addActionButton(_('Discard'), () => {
                        this.bga.actions.performAction('actDiscard', {cardId: this.playerHand.getSelection()[0].id});
                        this.playerHand.setSelectionMode('none');
                    }, {color: 'primary', disabled: this.playerHand?.getSelection()?.length == 0});
            }
        
            if (!this.myChests?.isEmpty() == true)
            {
                switch (stateName)
                {
                    case 'client_upgradeCannon':
                        this.statusBar.addActionButton(_('Upgrade Cannon'), () => {
                            let selectedCards = this.bustedCannons.getSelection().concat(this.operationalCannons.getSelection()).map((card) => card.id);
                            this.bga.actions.performAction('actPlayChest', {'chestId': this.clientStateArgs.chestId, 'cardIds': selectedCards}, {checkAction: false, checkPossibleAction: false});
                        }, 
                        {color: 'primary', disabled: this.bustedCannons.getSelection().length + this.operationalCannons.getSelection().length != 1});
                        this.statusBar.addActionButton(_('Cancel'), () => {
                            this.clientStateArgs = {};
                            this.bga.states.restoreServerGameState();
                        }, {color: 'secondary'});
                        break;

                    case 'client_rerollCannon':
                        this.statusBar.addActionButton(_('Reroll Cannon(s)'), () => {
                            this.bga.actions.performAction('actPlayChest', {'chestId': this.clientStateArgs.chestId, 'cardIds': this.operationalCannons.getSelection().map((card) => card.id)}, {checkAction: false, checkPossibleAction: false}, {color: 'primary', disabled: this.operationalCannons.getSelection().length > 0 && this.operationalCannons.getSelection().length <= this.clientStateArgs.counter});
                        },
                        {color: 'primary', disabled: this.operationalCannons.getSelection().length == 0});
                        this.statusBar.addActionButton(_('Cancel'), () => {
                            this.clientStateArgs = {};
                            this.bga.states.restoreServerGameState();
                        }, {color: 'secondary'});
                        break;

                    default:
                        let playableChests = {
                            'ExtraCannon': _('Play Chest: Extra Single Cannon'),
                            'Upgrade': _('Play Chest: Upgrade Cannon'),
                            '1Reroll': _('Play Chest: One Blank Cannon Die Reroll'),
                            '2Rerolls': _('Play Chest: Two Blank Cannon Die Rerolls')
                        };
                        let chestMap = {'ExtraCannon': true, 'Upgrade': true, '1Reroll': true, '2Rerolls': true};
                        let chests = this.myChests?.getCards();
                        if (chests == null)
                            break;

                        chests.forEach((chest) => {
                            if (playableChests[chest.value] != undefined && chestMap[chest.value])
                            {
                                chestMap[chest.value] = false;
                                if (chest.value === 'ExtraCannon')
                                    this.statusBar.addActionButton(playableChests[chest.value], () => this.bga.actions.performAction('actPlayChest', {'chestId':chest.id}, {checkAction: false, checkPossibleAction: false}));
                                else if (chest.value === 'Upgrade')
                                    this.statusBar.addActionButton(playableChests[chest.value], () => {
                                        this.clientStateArgs.chestId = chest.id;
                                        this.setClientState('client_upgradeCannon', {descriptionmyturn: _("${you} must choose a cannon to upgrade")});
                                    });
                                else if ((chest.value === '1Reroll' || chest.value === '2Rerolls') & args?.possibleActions?.includes('ShootYeTreasure'))
                                    this.statusBar.addActionButton(playableChests[chest.value], () => {
                                        this.clientStateArgs.chestId = chest.id;
                                        this.clientStateArgs.counter = Number(chest.value.charAt(0)); this.setClientState('client_rerollCannon', {descriptionmyturn: _("${you} must choose cannon(s) to reroll")});
                                        this.setClientState('client_rerollCannon', {descriptionmyturn: _("${you} must choose cannon(s) to reroll")});
                                    }, {color: 'primary'});
                            }
                        });
                }
                if (stateName == 'client_chestSelected')
                {
                    this.statusBar.addActionButton(_('Show/Hide Chest'), () => {
                        this.bga.actions.performAction('actFlipChest', {'chestId': this.clientStateArgs.chest.id}, {checkAction: false, checkPossibleAction: false});
                        this.clientStateArgs = {};
                        this.bga.states.restoreServerGameState();
                    });
                    this.statusBar.addActionButton(_('Cancel'), () => {
                        this.clientStateArgs = {};
                        this.bga.states.restoreServerGameState();
                    }, {color: 'secondary'});
                }
            }
        },      

        ///////////////////////////////////////////////////
        //// Utility methods/ Helper Functions!
        
        /*
        
            Here, you can defines some utility methods that you can use everywhere in your javascript
            script.
        
        */
        // Gives the index of the appropriate image in the WaterDeck.jpg (0 indexed)
        waterDeckIndexCard(card)
        {
            if (card.type === 'clearWater')
                return Number(card.type_arg) + 40;
            else if (this.items.includes(card.type))
                return this.items.indexOf(card.type);
//          else if (card.id === 'waterDrawPile-fake-top-card')
//              return this.waterDeckIndexCard('backside');
            else
            {
                console.log(`waterDeckIndexCard: card not recognized.`);
                this.printCard(card);   
            }
        },

        printCard: function(card)
        {
            console.log(`card.type: ${card.type}, card.type_arg: ${card.type_arg}, card.id: ${card.id}`); 
        },
        
        // Animation helpers
        correctGapUnderBoard: function()
        {
            var water = 0, treasure = 0, breaches = 0, cannons = 0;
            if (this.waterColumn.getCardCount() > 0)
                water = this.calculateStockHeight(this.waterColumn.getCardCount(), this.smallCardGap);

            if (this.treasureColumn.getCardCount() > 0)
                treasure = this.calculateStockHeight(this.treasureColumn.getCardCount(), this.smallCardGap);
            if (this.treasureColumnAttackDice?.isEmpty() === false)
                treasure += 50; // 30px die + 15px margin-top + 5px margin-bottom
        
            const permanentBreachNbr = dojo.query('.permanentBreach').length;
            if (permanentBreachNbr > 0)
                // 34 is height of a breach, 5 is margin-bottom, and +10 accounts for the slightly larger gap between permanent breaches and the next thing 
                breaches += permanentBreachNbr * (34 + 5) + 10; 
            if (this.bustedCannons.getCardCount() > 0)
                breaches += this.calculateStockHeight(this.bustedCannons.getCardCount(), this.bigCardGap); 
            if (this.breaches.getCardCount() > 0)
                breaches += this.calculateStockHeight(this.breaches.getCardCount(), this.bigCardGap); 
            if (this.bustedCannons.getCardCount() > 0 && this.breaches.getCardCount() > 0)
                breaches += 20; // Account for the gap between busted cannons and breaches?
            if (this.chests.getCardCount() > 0)
                breaches += 15 + this.chests.getCardCount() * 40;
            
            if (this.operationalCannons.getCardCount() > 0)
            {
                cannons = this.calculateStockHeight(this.operationalCannons.getCardCount(), this.bigCardGap); 
                if (this.cannonColumnAttackDice?.isEmpty() === false)
                    cannons += 45; // 30px die + 15px margin-bottom
            }

            // Account for dials in columns 
            var dialsCounter = {'bucket': 0, 'plunder': 0, 'patch': 0, 'fire': 0};
            for (var action in dialsCounter)
                dialsCounter[action] += dojo.query(`#${this.actionToColumn(action)}Dials > div.dial`).length; 
            var dialHeight = 102 + 10;
            water += dialsCounter['bucket'] * dialHeight;
            treasure += dialsCounter['plunder'] * dialHeight;
            breaches += dialsCounter['patch'] * dialHeight;
            cannons += dialsCounter['fire'] * dialHeight;

            gap = Math.max(water, treasure, breaches, cannons);
            gap += 30; // For the gap at the top and a gap at the bottom
            //console.log(`water:${water}\ntreasure:${treasure}\nbreaches:${breaches}\ncannons:${cannons}\ngap:${gap}`);

            dojo.style('gameCenter', 'marginBottom', `${gap}px`);
        },

        calculateStockHeight: function(count, gap)
        {
            return (count == 0) ? 0 : this.cardHeight + (count - 1) * gap;
        },

        actionToColumn: function(action)
        {
            const actionToColumnMapping = {'bucket': 'waterColumn', 'plunder': 'treasureColumn', 'patch': 'breachesColumn', 'fire': 'cannonsColumn'};
            return actionToColumnMapping[action];
        },

        resetBreachesSelection: function()
        {
            this.breaches.onSelectionChange = (selection, lastChanged) => {
                if (selection.length > 0) 
                {
                    this.bustedCannons.unselectAll();
                    this.chests.unselectAll();
                }
                this.updatePageTitle();
            };
            this.breaches.unselectAll();
        },

        addScreechEffect: function()
        {
            dojo.removeClass('sirensScreechDialsWrapper', 'hide');
            this.bga.gameArea.addLastTurnBanner('No talking until dials are revealed!');
        },

        removeScreechEffect: function()
        {
            dojo.addClass('sirensScreechDialsWrapper', 'hide');
            this.bga.gameArea.removeLastTurnBanner();
        },

        displayFinalState: function(hands, chests, enemyDefeated, refreshed = false)
        {
            console.log(chests);

            // Display Other Players' Hands
            currentPlayer = this.bga.players.getCurrentPlayerId() + '';
            const chestStocks = new Map();
            
            if (!this.bga.players.isCurrentPlayerSpectator())
            {
                chestStocks.set(currentPlayer, new BgaCards.LineStock(this.chestManager, document.getElementById('otherChestsDiv_'+currentPlayer), {}));
            }

            for (let playerId in hands)
            {
                if (playerId == currentPlayer)
                    continue;

                const otherHandWrapper = dojo.create('div', {'id': 'otherHand_'+playerId, 'class': 'whiteblock'}, 'otherHands');
                otherHandWrapper.innerHTML = `  
                        <b>${_(this.bga.players.getFormattedPlayerName(playerId)+"'s Hand")}</b>
                        <div id="otherHandDiv_${playerId}"></div>
                        <div id="otherChestsDiv_${playerId}" class="revealedChests"></div>
                    `;
                const otherHand = new BgaCards.LineStock(this.waterManager, document.getElementById('otherHandDiv_'+playerId), {});
                this.populateStock(otherHand, hands[playerId]);
                chestStocks.set(playerId, new BgaCards.LineStock(this.chestManager, document.getElementById('otherChestsDiv_'+playerId), {}));
            }
            
            
            // Reveal the other chests
            let chestStockSettings = (refreshed) ? {} : {fromStock: this.myChests};
            for (const chest of chests)
            {
                const location = chest.location;
                delete chest.location;

                if (location == currentPlayer)
                    chestStocks.get(location).addCard(chest, chestStockSettings);
                else if (Number(location) > 0)
                    chestStocks.get(location).addCard(chest);
                else if (location == '0')
                    (refreshed) ? this.chests.addCard(chest) : this.chests.setCardVisible(chest);
            }

            // Display Game End Condition
            this.bga.gameArea.addWinConditionBanner(enemyDefeated ? _('THE ENEMY IS DEFEATED') : _('THE SHIP SINKS'));
        },

        ///////////////////////////////////////////////////
        //// Player's action
        
        /*
        
            Here, you are defining methods to handle player's action (ex: results of mouse click on 
            game objects).
            
            Most of the time, these methods:
            _ check the action is possible at this game state.
            _ make a call to the game server
        
        */
        onCardClick: function(parentDiv, card)
        {
//          console.log(`Clicked card of type ${parentDiv}`);   
//          if (!this.current_player_is_active)
//              return;
//  
//
//          // Active player is attempting to take their turn
//          // We need to verify that this move is allowed and then hand it off to backend
//          const args = this.gamedatas.gamestate.args;
//
//          // Intervene for deck, there is only one option of what that card could be
//          if (parentDiv === 'deck')
//              card = {'id': args.possibleIdsDraw[0], 'type': 'backside', 'type_arg': '0'};
//          console.log('printing the card:');
//          console.log(card);
//
//          // TODO Consider keeping these additional safety checks in the final version? Would make troubleshooting harder right now tho
//          if (args.possibleActions.includes('Draw') && parentDiv === args.location) //&& args.possibleIdsDraw.includes(parseInt(card.id)))
//              this.bga.actions.performAction('actDraw', {cardId: card.id, location: parentDiv,});
//          else if (args.possibleActions.includes('Discard') && parentDiv === 'myHand') //&& args.possibleIdsDiscard.includes(parseInt(card.id)))
//              this.bga.actions.performAction('actDiscard', {cardId: card.id});
//          else if (args.possibleActions.includes('TemptingTune') && parentDiv === 'deck')
//              this.bga.actions.performAction('actTemptingTune', {});
        },

        onActualDialValueSelected: function(screech, actualValue)
        {
            if (screech != undefined && screech)
            {
                 this.bga.actions.performAction("actDeclareDial", {value: actualValue, location: actualValue});
            }
            else
            {
                var playerId = this.bga.players.getActivePlayerId();
                dojo.attr(`dial_${playerId}`, 'data-value', actualValue);
                this.clientStateArgs.actualValue = actualValue;
                this.setClientState('client_selectDialLocation', {
                    descriptionmyturn: _("${you} must select your \'Public\' Dial Action"),
                });
            }
        },

        
        ///////////////////////////////////////////////////
        //// Reaction to cometD notifications

        /*
            setupNotifications:
            
            In this method, you associate each of your game notifications with your local method to handle it.
            
            Note: game notification names correspond to "notifyAllPlayers" and "notifyPlayer" calls in
                  your weresinking.game.php file.
        
        */
        setupNotifications: function()
        {
            console.log( 'notifications subscriptions setup' );
            this.bgaSetupPromiseNotifications();    

            dojo.subscribe('sinkingProcedures', this, 'notif_sinkingProcedures');
            dojo.subscribe('dealWaterAndTreasure', this, 'notif_dealWaterAndTreasure');
            dojo.subscribe('rollEnemyDice', this, 'notif_rollEnemyDice');

            this.bga.gameui.notifqueue.setSynchronous('sinkingProcedures', 2000); // Wait 1000 miliseconds after executing sinkingProcedures handler
            this.bga.gameui.notifqueue.setSynchronous('dealWaterAndTreasure', 4000); // Wait 1000 miliseconds after executing dealWaterAndTreasure handler
            this.bga.gameui.notifqueue.setSynchronous('rollEnemyDice', 2000); // Wait 1000 miliseconds after executing rollEnemyDice handler

            // Ignore notifications! These notifications have private versions, communicating private information privy only to the current player
            this.notifqueue.setIgnoreNotificationCheck('actDraw', (notif) => (notif.args.player_id == this.player_id));
            this.notifqueue.setIgnoreNotificationCheck('actDiscard', (notif) => (notif.args.player_id == this.player_id));
            this.notifqueue.setIgnoreNotificationCheck('actPatch', (notif) => (notif.args.player_id == this.player_id && notif.args.problem === 'chest'));
        },  
        
        // From this point and below, you can write your game notifications handling methods
        notif_checkForBreaches: async function(notif)
        {
            console.log('notif_checkForBreaches');
            console.log(notif);
            
            // Attack dice that were moved need returned to the enemy sheet
            // Not super clear where this should go so just putting it in the notif of the first automatic action
            if (this.discardDice?.isEmpty() === false)
                this.enemyDice.addDice(this.discardDice.getDice(), {fromStock: this.discardDice, index: 0});
            if (this.cannonColumnAttackDice?.isEmpty() === false)
                this.enemyDice.addDice(this.cannonColumnAttackDice.getDice(), {fromStock: this.cannonColumnAttackDice, index: 0});
            if (this.treasureColumnAttackDice?.isEmpty() === false)
                this.enemyDice.addDice(this.treasureColumnAttackDice.getDice(), {fromStock: this.treasureColumnAttackDice, index: 0});

            for (var i = 0; i < notif.cards.length; i++)
            {
                await this.waterColumn.addCard(notif.cards[i], {fromStock: this.waterDeck,});
                this.correctGapUnderBoard();
            }
        },
        
        // Sinking procedures animation!
        // STEP 1) Remove the owest section of the ship from the game and take out its two Chest Tokens (without revealing them)
        // STEP 2) Place the Chest Tokens face-down at the bottom of the Breaches Column
        // STEP 3) Move the Threshold Sheet to the next level by either rotating or flipping it to its other side. Then tuck half of the sheet back under the Game Board so that only the current level shows and faces the same direction as the Game Board
        // STEP 4) Shuffle all cards in the Water Deck, Discard Pile, and the Water and Treasure Columns to create a new Water Deck
        // STEP 5) IF there are any Breach cards in the Breaches Column, discard all breach cards and gain 1 Permanent Breach Token. Add the Permanent Breach Token to the top of the Breaches Column.
        // STEP 6) Flip over the First Mate Scroll and continue the round on Step 3 of the duties checklist.
        notif_sinkingProcedures: async function(notif)
        {
            console.log('notif_sinkingProcedures');
            console.log(notif);
    
            // Create a chest for each chest
            notif.chests?.forEach(id => this.chests.addCard({'id': id, 'value': 'Backside'}));

            // Adjust water threshold sheet
            switch (notif.thresholdLevel)
            {   
                case 1: case 3:
                    dojo.style('thresholdSheet', 'transform', 'rotateZ(180deg)');
                    dojo.addClass('thresholdSheet', `threshold_${notif.playerNbr}players_level${notif.thresholdLevel+1}`);  
                    dojo.removeClass('thresholdSheet', `threshold_${notif.playerNbr}players_level${notif.thresholdLevel}`); 
                    break;

                case 2:
                    dojo.style('thresholdSheet', 'transform', 'rotateX(180deg)');

                    dojo.addClass('thresholdSheet', `threshold_${notif.playerNbr}players_level${notif.thresholdLevel+1}`);  
                    dojo.removeClass('thresholdSheet', `threshold_${notif.playerNbr}players_level${notif.thresholdLevel}`); 
                    dojo.style('thresholdSheet', 'transform', 'rotateX(0deg)');
                    break;
            }
            console.log('Threshold sheet adjusted.'); //TEST

            // Rebuild the water deck with all available cards (water column, treasure column, discard, deck) and shuffle
            this.waterDeck.addCards(this.waterDiscard.getCards().map(card => ({id: card.id})));
            this.waterDeck.addCards(this.waterColumn.getCards().map(card => ({id: card.id})));
            this.waterDeck.addCards(this.treasureColumn.getCards().map(card => ({id: card.id})));
            //this.waterDeck.setCardNumber(notif.deckNbr);
            await this.waterDeck.shuffle().then(() => console.log('Water deck shuffled for reals this time.'));
            
            // Manage the breaches as well
            if (this.breaches.getCardCount() > 0)
            {
                this.breachesDeck.addCards(this.breaches.getCards().map(card => ({id: card.id,})));
                dojo.style('permanentBreaches', 'display', 'block');
                dojo.create('div', {class: 'permanentBreach'}, 'permanentBreaches');
                this.permanentBreaches++;
                this.correctBreachesColumnSpacing();
                console.log('Permanent breach added.'); 
            }
    
            dojo.addClass('ship', 'shipLevel' + (notif.thresholdLevel+1));
            dojo.removeClass('ship', 'shipLevel' + notif.thresholdLevel);
            dojo.removeClass('ship', 'shipLevelNaN'); // I cant figure out where the NaN class is coming from but not hard to get rid of it

            this.correctGapUnderBoard();
        },

        notif_dealWaterAndTreasure: async function(notif)
        {
            console.log('notif_dealWaterAndTreasure');
            console.log(notif);

            // Deal the necessary water and treasure cards
            for (var i = 0; i < notif.cards.length; i++)
            {
                card = notif.cards[i];
                if (card.type === 'backside' || card.type === 'clearWater')
                    await this.waterColumn.addCard(card, {fromStock: this.waterDeck,});
                else
                    await this.treasureColumn.addCard(card, {fromStock: this.waterDeck,}).then(() => console.log("Added " + card.type + " to treasure column"));
                this.correctGapUnderBoard();
            }
        },

        notif_rollEnemyDice: function(notif)
        {
            console.log('notif_rollEnemyDice');
            console.log(notif);
        
            // Get the enemy dice, update their face values to match the new values from the notif, and play the die rolling animation
            // Now the dice looks complicated because we roll only the dice which are specified in the notif, filtering out the rest
            var dice = this.enemyDice.getDice().map((die) => notif.diceRollMapping.hasOwnProperty(die.id) ? die : null);
            dice = dice.filter(die => die != null);
            dice.forEach(die => die.face = notif.diceRollMapping[die.id]);
            this.enemyDice.rollDice(dice, {duration: [800, 1200]});
        },

        notif_firedCannons: function(notif)
        {
            console.log('notif_firedCannons');
            console.log(notif);
            
            var dice = this.operationalDice.getDice().map((die) => notif.rolls.hasOwnProperty(die.id) ? die : null);
            dice = dice.filter(die => die != null);
            dice.forEach(die => die.face = notif.rolls[die.id].value);
            this.operationalDice.rollDice(dice, {duration: [800, 1200]});

            if (notif.hitNbr > 0)
            {
                dojo.addClass('damageTokenSpaces', 'enemy' + notif.newHp + 'HP');
        
                // If there were any changes to the enemy dice update accordingly
                for (var i = 0; i < notif.enemyDiceChanged.length; i++)
                {
                    // Enemy loses attack dice
                    if (this.enemyDice.contains(notif.enemyDiceChanged[i]))
                    {
                        this.enemyDice.removeDie(notif.enemyDiceChanged[i]);
                    }
                    // Enemy gains more attack dice
                    else
                    {
                        this.enemyDice.addDie(notif.enemyDiceChanged[i]);
                    }
                    // If its 0 then no change in attack dice so no action needed
                }
            }
        },

        notif_resolveBasicWater: function(notif)
        {
            console.log('notif_resolveBasicWater');
            console.log(notif);

            this.waterColumn.addCard(notif.card, {fromStock: this.waterDeck});
            this.correctGapUnderBoard();
        },

        notif_resolveBasicBreach: function(notif)
        {
            console.log('notif_resolveBasicBreach');
            console.log(notif);

            this.breaches.addCard(notif.card, {fromStock: this.breachesDeck});
            this.correctGapUnderBoard();
        },

        notif_resolveBasicCannon: function(notif)
        {
            console.log('notif_resolveBasicCannon');
            console.log(notif);
        
            var card = notif.card;
            card.location = 'breachesColumn';
            dojo.style('bustedCannons', 'display', 'flex');
            this.bustedCannons.addCard(card, {fromStock: this.operationalCannons});
            
            // We have to find the correct die so the value doesnt change
            var bustedDie = null;
            for (const die of this.operationalDice.getDice())
            {
                if (die.id == notif.card.id)
                {
                    bustedDie = die;
                    break;
                }
            }
            this.bustedDice.addDie(bustedDie, {fromStock: this.operationalDice});
            this.correctGapUnderBoard();
        },

        notif_actDeclareDial: async function(notif)
        {
            console.log('notif_actDeclareDial');
            console.log(notif);
        
            // Necessary info
            var dialId = `dial_${notif.player_id}`;
            var color = this.gamedatas.players[Number(notif.player_id)].color;
            var targetLocation = notif.screech ? 'sirensScreechDials' : this.actionToColumn(notif.dial_location_shorthand) + 'Dials';
            var targetLocationElement = document.getElementById(targetLocation);
            
            // Hide the dial icon in the corresponding player panel
            //dojo.addClass(`dialIcon_${notif.player_id}`, 'hide');
        
            // If the player who declared is not the current player we create a dial above their player panel
            var dialElement = document.getElementById(dialId);
            if (this.player_id == notif.player_id)
                dojo.attr(dialElement, 'data-value', 'backside');

////          Code for making the declared dial come from the player panel
//            if (this.player_id != notif.player_id)
//            {
//                var playerPanel = this.getPlayerPanelElement(notif.player_id);
//                dialElement = dojo.create('div', {
//                    'id': dialId, 
//                    'class': 'dial',
//                    'data-value': 'backside', 
//                    'data-color': color,
//                }, playerPanel);
//            }
//            else
//                dojo.attr(dialElement, 'data-value', 'backside');
            
            await this.animationManager.slideAndAttach(dialElement, targetLocationElement);

            // Correct whitespace
            this.correctGapUnderBoard();
        },

        notif_revealDials: async function(notif)
        {
            console.log('notif_revealDials');
            console.log(notif);

            for (var player in notif.dials)
            {
                dojo.attr(`dial_${player}`, 'data-value', notif.dials[player]['dial_value']);
            }   

            // If this player lied, move their dial to the correct column
            for (var i = 0; i < notif.new_turn_order.length; i++)
            {
                var player = notif.new_turn_order[i];
                var dialInfo = notif.dials[player];
                
                if (dialInfo['dial_value'] !== dialInfo['dial_location'] || notif.screech)
                {
                    var dialElement = document.getElementById(`dial_${player}`);
                    var containerElement = document.getElementById(this.actionToColumn(dialInfo['dial_value']) + 'Dials');
                    await this.animationManager.slideAndAttach(dialElement, containerElement, {duration: 750});
                    this.correctGapUnderBoard();
                }
            }

            if (notif.screech)
                this.removeScreechEffect();
        },

        notif_actDraw: function(notif)
        {
            console.log('notif_actDraw');
            console.log(notif);

            var card = {'id': Number(notif.card.id), 'type': notif.card.type, 'type_arg': Number(notif.card.type_arg)};

            var source = null;
            switch (notif.card.location)
            {
                case 'waterColumn':
                    source = this.waterColumn;
                    break;
                    
                case 'treasureColumn':
                    source = this.treasureColumn;
                    break;

                case 'skullsairsStash':
                    source = this.specialLocation;
                    break;

                default:
                    source = this.waterDeck;
                    break;
            }
            source.removeCard(card, {slideTo: this.getPlayerPanelElement(notif.player_id)});
            
            this.handSizeCounters[notif.player_id].incValue(1);
            this.correctGapUnderBoard();
        },

        notif_actDrawPrivate: function(notif)
        {
            console.log('notif_actDrawPrivate');
            console.log(notif);
            
            var card = {'id': notif.card.id, 'type': notif.card.type, 'type_arg': notif.card.type_arg};
            console.log(card);

            var source = null;
            switch (notif.card.location)
            {
                case 'waterColumn':
                    source = this.waterColumn;
                    break;
                    
                case 'treasureColumn':
                    source = this.treasureColumn;
                    break;

                case 'skullsairsStash':
                    source = this.specialLocation;
                    break;

                default:
                    source = this.waterDeck;
                    break;
            }
        
            this.playerHand.addCard(card, {fromStock: source});
            this.handSizeCounters[this.player_id].incValue(1);
            this.correctGapUnderBoard();
        },

        notif_actDiscard: function(notif)
        {
            console.log('notif_actDiscard');
            console.log(notif);

            card = {'id': notif.card.id, 'type': notif.card.type, 'type_arg': notif.card.type_arg};
            if (notif.location === 'discard')
            {
                this.waterDiscard.addCard(card);
                this.waterDiscard.setCardVisible(card, false);
            }
            else if (notif.location === 'sharksBelly')
            {
                this.specialLocation.addCard(card);
                this.specialLocation.setCardVisible(card, false);
            }
            else if (notif.location === 'skullsairsStash')
            {
                this.specialLocation.addCard(card);
                this.specialLocation.setCardVisible(card, true);
            }
            this.handSizeCounters[notif.player_id].incValue(-1);
        },

        notif_actDiscardPrivate: function(notif)
        {
            console.log('notif_actDiscardPrivate');
            console.log(notif);
    
            card = {'id': notif.card.id, 'type': notif.card.type, 'type_arg': notif.card.type_arg};
            if (notif.location === 'discard')
                this.waterDiscard.addCard(card);
            else if (notif.location === 'sharksBelly')
                this.specialLocation.addCard(card);
            this.waterDiscard.setCardVisible(card, false);
            this.handSizeCounters[this.player_id].incValue(-1);
        },

        notif_discard: function(notif)
        {
            console.log('notif_discard');
            console.log(notif);

            card = {'id': notif.card.id, 'type': notif.card.type, 'type_arg': notif.card.type_arg};
            if (notif.location === 'discard')
            {
                this.waterDiscard.addCard(card);
                this.waterDiscard.setCardVisible(card, false);
            }
            else if (notif.location === 'sharksBelly')
            {
                this.specialLocation.addCard(card);
                this.specialLocation.setCardVisible(card, false);
            }
            else if (notif.location === 'skullsairsStash')
            {
                this.specialLocation.addCard(card);
                this.specialLocation.setCardVisible(card, true);
            }
            if (notif.player_id > 0)
                this.handSizeCounters[notif.player_id].incValue(-1);
            
        },

        notif_actPatch: function(notif)
        {
            console.log('notif_actPatch');
            console.log(notif);
            
            switch (notif.problem)
            {
                case 'cannon':
                    // Move the repaired cannon to the Cannons coloumn
                    this.operationalCannons.addCard(notif.card);
                    
                    // Move the associated die as well
                    var cannonsDie = null; 
                    for (const die of this.bustedDice.getDice())
                    {
                        if (die.id == notif.card.id)
                        {
                            cannonsDie = die;
                            break;
                        }
                    }
                    this.operationalDice.addDie(cannonsDie, {fromStock: this.bustedDice});
                    break;

                case 'breach':
                    // Fix breaches selection (since it may be forcefully selecting a multi-breach)
                    this.resetBreachesSelection();
                    this.breachesDeck.addCard(notif.card);
                    break;

                case 'chest':
                    this.chests.unselectAll();
                    this.otherPlayersChests.get(Number(notif.player_id)).addCard(notif.chest, {fromStock: this.chests});
                    this.chestSizeCounters[notif.player_id].incValue(1);
                    break;
            }
            
        },

        notif_actPatchPrivate: function(notif)
        {
            switch (notif.problem)
            {
                case 'chest':
                    this.myChests.addCard(notif.chest, {fromStock: this.chests}).then(() => {
                        let element = this.myChests.getCardElement(notif.chest);
                        dojo.create('div', {'class': 'myChestVisibility', 'data-chest-hidden': '1'}, element);
                    });
                    this.chestSizeCounters[this.bga.players.getCurrentPlayerId()].incValue(1);
                    break;
            }
        },

        notif_actPlayCard: function(notif)
        {
            console.log('notif_actPlayCard');
            console.log(notif);
            
            // Heres a big switch statement for all the cards and their descriptions 
            // Handles specific animations on a card by card basis
            switch (notif.cardName)
            {
                // Swap this card with 1 random card in another player's hand.
                case 'bottleORum':
                    break;
        
                case 'captainsKey':
                // Take 1 Chest Token from the Breaches Column.
                    break;
        
                // Change your Dial to a different action.
                case 'crackedCompass':
                    break;
        
                // Ignore 1 cannon result.
                case 'decoyCannon':
                    break;
        
                // Peek at the top 5 cards of the Discard Pile. Reveal all Treasures and add them to your hand.
                case 'fishingNet':
                    break;
        
                // Peek at 1 random card in a player's hand. If it\'s a Treasure, swap it with a Treasure in your hand.
                case 'fishingRod':
                    break;
        
                // Roll 1 Single-Shot die against the enemy for each cannon card in the Breaches Column.
                case 'flintPistol':
                    break;
        
                // Peek at the top 3 cards of the Water Deck. You may reveal 1 Gem and add it to your hand.
                case 'gemSifter':
                    break;
        
                // Swap this card with a card in the Treasure Column. | ￼Accept incoming change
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
                    break;
        
                // Ignore 1 Angered result this round.
                case 'hurdyGurdy':
                    break;
        
                // Shark cards  
                // Move the top 3 cards from the Shark's Belly to the Discard.
                case 'fishyBait':
                    break;
        
                // Ignore all Submerged results this round.
                case 'cheekyChum':
                    break;
        
                // Sirens' cards
                // Ignore all Screech results this round.
                case 'sirenSilencers':
                    break;
        
                // Before resolving dice, flip all Basic Attack dice to their opposite sides.
                case 'sirenShiner':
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
                case 'boneClub':
                    break;
        
                // Reveal a card in the Water Column. If it's a Treasure, add it to your hand.
                case 'harpoon':
                    break;
        
                // Roll 1 Triple-Shot die against the enemy. On a miss, deal a Breach card to the Breaches Column.
                case 'grenado':
                    break;
        
                // Reveal a player's Dial. If they lied, draw 2 cards from the Water Deck. Otherwise, discard 2 cards.
                case 'spyGlass':
                    break;
            }
            this.correctGapUnderBoard();    
        },

        notif_actPlayChest: function(notif)
        {
            console.log('notif_actPlayChest');
            console.log(notif);

            switch (notif.chest.value)
            {
                case 'ExtraCannon':
                    this.operationalCannons.addCard(notif.cannon);
                    this.operationalDice.addDie(notif.die);
                    break;
                    
                case 'Upgrade':
                    if (notif.oldCannon.location === 'cannonsColumn')
                    {
                        let cards = this.operationalCannons.getCards();
                        var cardIndex = -1;
                        for (var i = 0; i < cards.length; i++)
                        {
                            if (cards[i].id === notif.oldCannon.id)
                            {
                                cardIndex = i; 
                                break;
                            }
                        }
                        console.log('Card index found: ' + cardIndex);
                        console.log(cards);
                        cards[i] = notif.newCannon;
                        this.operationalCannons.removeAll();
                        this.operationalCannons.addCards(cards);
//                      this.operationalCannons.removeCard(notif.oldCannon);
//                      this.operationalCannons.addCard(notif.newCannon, {index: cardIndex});
                    }
                    else
                    {
                        this.bustedCannons.removeCard(notif.oldCannon);
                        this.bustedCannons.addCard(notif.newCannon);
                    }
                    
                    let dieStock = notif.oldCannon.location === 'cannonsColumn' ? this.operationalDice : this.bustedDice;
                    let dice = dieStock.getDice();
                    for (var i = 0; i < dice.length; i++)
                    {
                        if (dice[i].id === notif.oldCannon.id)
                        {
                            dieStock.removeDie(dice[i]);
                            dieStock == this.bustedDice ? dieStock.addDie(notif.newDie) : dieStock.addDie(notif.newDie, {index: i});
                            break;
                        }
                    }
                    this.bga.states.restoreServerGameState();
                    break;
                
                case '1Reroll':
                case '2Rerolls':
                    this.bga.states.restoreServerGameState();
                    break;
            }
                
            if (notif.player_id == this.bga.players.getCurrentPlayerId()+'')
            {
                this.myChests.removeCard(notif.chest, {fadeOut: true});
                this.clientStateArgs = {};
            }
            else
                this.otherPlayersChests.get(Number(notif.player_id)).removeCard(notif.chest, {fadeOut: true});

            this.chestSizeCounters[notif.player_id].incValue(-1);
            this.updatePageTitle();
        },

        notif_actFlipChest: function(notif)
        {
            console.log('notif_actFlipChest');
            console.log(notif);

            if (notif.player_id !== this.bga.players.getCurrentPlayerId()+'')
            {
                let otherPlayerChestStock = this.otherPlayersChests.get(Number(notif.player_id));
                let otherPlayerChests = otherPlayerChestStock.getCards();

                for (var i = 0; i < otherPlayerChests.length; i++)
                {
                    let chest = otherPlayerChests[i];
                    if (chest.id+'' === notif.chest.id)
                    {
                        otherPlayerChestStock.removeCard(chest);

                        delete notif.chest.location;
                        delete notif.chest.hidden;
                        otherPlayerChestStock.addCard(notif.chest);
                        break;
                    }
                }

            }
            else
            {
                let chestElement = this.myChests.getCardElement(notif.chest);
                let chestVisibilityElement = dojo.query("> .myChestVisibility", chestElement)[0];
                dojo.attr(chestVisibilityElement, 'data-chest-hidden', notif.chest.hidden);
            }
        },

        notif_roundUpkeep: function(notif)
        {
            // Reset dials for a new round 
            for (var i = 0; i < this.gamedatas.dials.length; i++)
            {
                const dial = this.gamedatas.dials[i];
                const dialElement = document.getElementById('dial_'+dial.id);
                const target = (dial.id == this.bga.players.getCurrentPlayerId()+'') ? 'myCharacterItemsWrapper' : 'otherPlayer_' + dial.id;
                if (target[0] == 'o')
                    dojo.attr(dialElement, 'data-value', 'backside');
                this.animationManager.slideAndAttach(dialElement, document.getElementById(target));
            }
    
            // Place the First Mate token next to the new first mate
            const target = (notif.firstMate == this.bga.players.getCurrentPlayerId()+'') ? 'myCharacterItemsWrapper' : 'otherPlayer_' + notif.firstMate;
            this.animationManager.slideAndAttach(document.getElementById('dutiesChecklist'), document.getElementById(target));
        },

        notif_endScores: function(notif)
        {
            console.log('notif_endScores');
            console.log(notif);

            this.displayFinalState(notif.hands, notif.allChests, notif.enemyDefeated);
        },
        
        // Kraken ~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~
        notif_resolveKrakenSplash: function(notif)
        {
            console.log('notif_resolveKrakenSplash');
            console.log(notif);
            var card = notif.card;
            card.type = 'backside';
            
            this.waterColumn.addCard(card, {fromStock: this.treasureColumn, initialSide: 'front', finalSide: 'back'});
        },

        notif_resolveKrakenAngered: function(notif)
        {
            console.log('notif_resolveKrakenAngered');
            console.log(notif);

            var dice = this.enemyDice.getDice();
            for (var i = 0; i < dice.length; i++)
            {
                if (dice[i].color == 'Kraken' && dice[i].face == 5)
                {
                    this.discardDice.addDie(dice[i], {fromStock: this.enemyDice});
                    break;
                }
            }
        },

        // Shark ~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~
        notif_resolveSharkChompChomp: function(notif)
        {
            console.log('notif_resolveSharkChompChomp');   
            console.log(notif);

            var dice = this.enemyDice.getDice();
            for (var i = 0; i < dice.length; i++)
            {
                if (dice[i].color == 'Shark' && dice[i].face == 2)
                {
                    this.discardDice.addDie(dice[i], {fromStock: this.enemyDice});
                    break;
                }
            }
        },

        notif_resolveSharkSubmerged: function(notif)
        {
            console.log('notif_resolveSharkSubmerged');   
            console.log(notif);

            var dice = this.enemyDice.getDice();
            for (var i = 0; i < dice.length; i++)
            {
                if (dice[i].color == 'Shark' && dice[i].face == 5)
                {
                    this.cannonColumnAttackDice.addDie(dice[i], {fromStock: this.enemyDice});
                    break;
                }
            }
        },

        // Move all cards from the Shark's Belly into the Water Column
        notif_theSharkReactsToDamage: function(notif)
        {

            console.log('notif_theSharkReactsToDamage');
            console.log(notif);

            notif.cardIds.forEach((id) => this.waterColumn.addCard({'id': id, 'type': 'backside', 'type_arg': 0}));
        },

        // Sirens ~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~
        notif_resolveTemptingTune: function(notif)
        {
            console.log('notif_resolveTemptingTune');
            console.log(notif);

            var dice = this.enemyDice.getDice();
            for (var i = 0; i < dice.length; i++)
            {
                if (dice[i].color == 'Sirens' && dice[i].face == 2)
                {
                    this.treasureColumnAttackDice.addDie(dice[i], {fromStock: this.enemyDice});
                    break;
                }
            }
        },

        notif_resolveScreech: function(notif)
        {
            console.log('notif_resolveScreech');
            console.log(notif);
            
            this.addScreechEffect();
        },

        // Skullsairs ~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~
        notif_resolveBoardingParty: function(notif)
        {
            console.log('notif_resolveBoardingParty');
            console.log(notif);

            this.specialLocation.addCard(notif.card, {fromStock: this.treasureColumn});           
            this.correctGapUnderBoard();
        },
   });             
});
