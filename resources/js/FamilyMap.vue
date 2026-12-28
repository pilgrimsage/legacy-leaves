<script setup lang="ts">
import { shallowRef, watch, nextTick, onUnmounted } from "vue";
import {
    VueFlow,
    Handle,
    Position,
    MarkerType,
    useVueFlow,
    type Node,
    type Edge,
} from "@vue-flow/core";
import { Controls } from "@vue-flow/controls";
import "@vue-flow/core/dist/style.css";
import "@vue-flow/core/dist/theme-default.css";
import "@vue-flow/controls/dist/style.css";
import ELK from "elkjs/lib/elk-api";
import workerUrl from "elkjs/lib/elk-worker.min.js?url";
const props = defineProps<{ tree: Family }>();
defineEmits<{ edit: [id: number] }>();
const elk = new ELK({ workerUrl });
const { fitView } = useVueFlow();
const nodes = shallowRef<Node[]>([]),
    edges = shallowRef<Edge[]>([]);
let revision = 0;
onUnmounted(() => {
    revision++;
    elk.terminateWorker();
});
watch(
    () => props.tree,
    async (tree) => {
        const current = ++revision;
        const placed = await elk.layout({
            id: "tree",
            layoutOptions: {
                "elk.algorithm": "layered",
                "elk.direction": "DOWN",
                "elk.spacing.nodeNode": "60",
                "elk.layered.spacing.nodeNodeBetweenLayers": "85",
            },
            children: tree.people.map((p) => ({
                id: String(p.id),
                width: 178,
                height: 76,
            })),
            edges: tree.links
                .filter((l) => l.kind === "parent")
                .map((l) => ({
                    id: "link-" + l.id,
                    sources: [String(l.source)],
                    targets: [String(l.target)],
                })),
        });
        if (current !== revision) return;
        nodes.value = (placed.children ?? []).map((n) => ({
            id: n.id,
            type: "member",
            position: { x: n.x ?? 0, y: n.y ?? 0 },
            data: tree.people.find((p) => p.id === Number(n.id)),
        }));
        edges.value = tree.links.map((l) => {
            const spouse = l.kind === "spouse";
            const reverse =
                spouse &&
                nodes.value.find((n) => +n.id === l.source)!.position.x >
                    nodes.value.find((n) => +n.id === l.target)!.position.x;
            return {
                id: "link-" + l.id,
                source: String(reverse ? l.target : l.source),
                target: String(reverse ? l.source : l.target),
                sourceHandle: spouse ? "right" : "bottom",
                targetHandle: spouse ? "left" : "top",
                type: spouse ? "default" : "smoothstep",
                style: spouse
                    ? {
                          stroke: "#ae6429",
                          strokeWidth: 2,
                          strokeDasharray: "5 4",
                      }
                    : { stroke: "#225640", strokeWidth: 2 },
                markerEnd: spouse ? undefined : MarkerType.ArrowClosed,
            };
        });
        await nextTick();
        requestAnimationFrame(() => fitView({ padding: 0.18, maxZoom: 1 }));
    },
    { immediate: true },
);
</script>
<template>
    <div class="map">
        <VueFlow
            :nodes="nodes"
            :edges="edges"
            :nodes-connectable="false"
            :delete-key-code="null"
            :min-zoom="0.08"
            fit-view-on-init
            @node-click="
                (editEvent) => $emit('edit', Number(editEvent.node.id))
            "
        >
            <template #node-member="{ data }">
                <Handle
                    id="top"
                    type="target"
                    :position="Position.Top"
                /><Handle id="left" type="target" :position="Position.Left" />
                <div class="person">
                    <img
                        v-if="data.photo"
                        :src="
                            '/trees/' +
                            tree.id +
                            '/people/' +
                            data.id +
                            '/photo?v=' +
                            data.updated_at
                        "
                        alt=""
                    /><b v-else>{{ data.name[0] }}</b>
                    <div>
                        <strong>{{ data.name }}</strong>
                        <div v-if="data.birth_year">
                            b. {{ data.birth_year }}
                        </div>
                    </div>
                </div>
                <Handle
                    id="bottom"
                    type="source"
                    :position="Position.Bottom"
                /><Handle id="right" type="source" :position="Position.Right" />
            </template>
            <Controls :show-interactive="false" />
        </VueFlow>
    </div>
</template>
<style>
.map {
    height: 420px;
    border: 1px solid #ced9cc;
    border-radius: 18px;
    overflow: hidden;
    background: radial-gradient(#ced9cc 1px, transparent 1px) 0 0/18px 18px
        #fdfcf6;
}
.person {
    width: 178px;
    height: 76px;
    display: flex;
    gap: 10px;
    align-items: center;
    padding: 12px;
    background: white;
    border: 1px solid #65866a;
    border-radius: 14px;
    box-shadow: 0 4px 12px #223b2614;
    font-size: 14px;
}
.person strong {
    display: -webkit-box;
    -webkit-line-clamp: 2;
    -webkit-box-orient: vertical;
    overflow: hidden;
}
.person b,
.person img {
    width: 38px;
    height: 38px;
    flex: none;
    border-radius: 50%;
    background: #dfe9db;
    object-fit: cover;
    text-align: center;
    font: 22px/38px Georgia;
}
.map .vue-flow__handle {
    opacity: 0;
}
.map .vue-flow__controls-button {
    color: #183e31;
    padding: 5px;
}
</style>
