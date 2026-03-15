(function (blocks, element, blockEditor, components) {
    var el = element.createElement;
    var useBlockProps = blockEditor.useBlockProps;
    var TextControl = components.TextControl;
    var Placeholder = components.Placeholder;

    blocks.registerBlockType('fs-game/game-block', {
        title: 'FS Game',
        icon: 'games',
        category: 'widgets',
        attributes: {
            preview: {
                type: 'boolean',
                default: false
            }
        },
        edit: function (props) {
            var blockProps = useBlockProps();
            return el(
                'div',
                blockProps,
                el(Placeholder, {
                    icon: 'games',
                    label: 'FS Game',
                    instructions: 'game'
                })
            );
        },
        save: function () {
            return null;
        }
    });
})(
    window.wp.blocks,
    window.wp.element,
    window.wp.blockEditor,
    window.wp.components
);